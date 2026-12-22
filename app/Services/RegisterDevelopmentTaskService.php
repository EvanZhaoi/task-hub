<?php

namespace App\Services;

use App\Integrations\Personnel\PersonnelUser;
use App\Models\DevelopmentSystem;
use App\Models\Task;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterDevelopmentTaskService
{
    /**
     * 在两种发布事务中保存系统快照和收件人，SMTP 交给调度器。
     *
     * @param  list<PersonnelUser>  $members
     */
    public function execute(Task $task, string $choice, array $members = []): void
    {
        $system = null;
        if (ctype_digit($choice)) {
            $system = DevelopmentSystem::where('enabled', true)->sharedLock()->find($choice);
            if (! $system) {
                throw ValidationException::withMessages(['system' => '系统已停用或不存在，请重新选择。']);
            }
        }
        DB::table('task_development')->insert([
            'task_id' => $task->id, 'system_id' => $system?->id,
            'system_type' => $system ? 'EXISTING' : $choice,
            'system_name_snapshot' => $system?->name ?? ($choice === 'NEW' ? '新系统开发' : '其他（无关联系统）'),
        ]);

        $direct = $task->assignment_type === 'DIRECT';
        $recipients = $direct
            ? collect($members)->mapWithKeys(fn ($p) => [$p->employeeNo() => $p->eibEmail()])
            : UserSubscription::developers()->pluck('email', 'employee_no');
        $rows = [];
        foreach ($recipients as $number => $email) {
            if (! $direct && PersonnelUser::normalizeEmployeeNo((string) $number) === PersonnelUser::normalizeEmployeeNo($task->created_by)) {
                continue;
            }
            $rows[] = [
                'task_id' => $task->id, 'notification_type' => $direct ? 'DIRECT' : 'INVITE',
                'employee_no' => (string) $number, 'email' => $direct ? $email : null,
                'available_at' => now(), 'updated_at' => now(),
            ];
        }
        foreach (array_chunk($rows, 100) as $chunk) {
            DB::table('notification_outbox')->insert($chunk);
        }
    }
}
