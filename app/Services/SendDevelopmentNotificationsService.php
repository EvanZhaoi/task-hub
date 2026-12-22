<?php

namespace App\Services;

use App\Models\Task;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendDevelopmentNotificationsService
{
    public function execute(): void
    {
        // 仅领取当前要发送的一封，避免事务锁跨越 SMTP 请求。
        $until = microtime(true) + 45;
        $queue = DB::table('notification_outbox');
        // 中断时 SMTP 可能已经收信；标记待核实，不盲目重发。
        $uncertain = (clone $queue)->where('status', 'SENDING')->where('updated_at', '<', now()->subMinutes(15))
            ->update(['status' => 'UNKNOWN', 'updated_at' => now()]);
        if ($uncertain) {
            Log::warning('存在发送结果待核实的任务邮件。', ['count' => $uncertain]);
        }
        $rows = (clone $queue)->where('status', 'PENDING')->where('available_at', '<=', now())
            ->orderBy('available_at')->orderBy('id')->limit(50)->get();
        foreach ($rows as $row) {
            if (microtime(true) >= $until) {
                break;
            }
            $record = (clone $queue)->where('id', $row->id);
            $attempt = $row->attempts + 1;
            if (! (clone $record)->where('status', 'PENDING')->where('attempts', $row->attempts)
                ->update(['status' => 'SENDING', 'updated_at' => now(), 'attempts' => $attempt])) {
                continue;
            }
            $context = ['task_id' => $row->task_id, 'employee_no' => $row->employee_no,
                'notification_type' => $row->notification_type, 'attempt' => $attempt];
            try {
                $status = $this->deliver($row);
            } catch (Throwable $error) {
                $status = $attempt >= 3 ? 'FAILED' : 'PENDING';
                Log::error('任务通知发送失败。', $context + ['exception' => $error::class]);
            }
            $record->update(['status' => $status, 'updated_at' => now(), 'available_at' => now()->addMinutes($attempt * 2)]);
            Log::info('任务邮件处理结果。', $context + ['status' => $status]);
        }
    }

    private function deliver(object $row): string
    {
        $task = Task::with('development')->find($row->task_id);
        $invite = $row->notification_type === 'INVITE';
        if (! $task || $task->business_type !== 'DEVELOPMENT') {
            return 'SKIPPED';
        }
        if ($invite) {
            if ($task->assignment_type !== 'BIDDING' || $task->status !== 'OPEN'
                || ! $task->bidding_deadline?->isFuture() || $task->created_by === $row->employee_no) {
                return 'SKIPPED';
            }
            $email = UserSubscription::developers()->where('employee_no', $row->employee_no)->value('email');
        } else {
            if ($task->assignment_type !== 'DIRECT' || $task->status !== 'ASSIGNED'
                || ! $task->assignees()->where('user_id', $row->employee_no)->exists()) {
                return 'SKIPPED';
            }
            $email = $row->email;
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return 'SKIPPED';
        }

        $title = $invite ? '新的开发任务招标' : '您有新的指派任务';
        $lines = [
            $invite ? '欢迎参与以下开发任务的投标。' : '您已被指定参与以下开发任务。',
            '任务名称：'.$task->title,
            '关联系统：'.$task->development?->system_name_snapshot,
            '发布人员：'.($task->created_by_snapshot['displayName'] ?? $task->created_by),
            '任务预算：¥'.number_format((float) $task->budget, 2),
            '复杂度：'.(['LOW' => '低', 'MEDIUM' => '中等', 'HIGH' => '高'][$task->complexity] ?? '-'),
            '是否紧急：'.($task->is_urgent ? '是' : '否'),
            '期望交付：'.$task->expected_delivery?->toDateString(),
        ];
        if ($invite) {
            $lines[] = '招标截止：'.$task->bidding_deadline->format('Y-m-d H:i');
            $lines[] = '可在个人设置中关闭开发人员身份，取消招标邀请。';
        }
        $lines[] = '查看任务：'.route('tasks.show', $task->id);
        // 每次创建独立邮件，不共用收件人列表。
        $sent = Mail::raw(implode("\n", $lines), fn ($message) => $message->to($email)->subject("【TaskHub】{$title}：".$task->title));

        return $sent ? 'SENT' : 'SKIPPED';
    }
}
