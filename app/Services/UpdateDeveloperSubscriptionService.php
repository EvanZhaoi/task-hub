<?php

namespace App\Services;

use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateDeveloperSubscriptionService
{
    public function execute(CurrentUserService $actor, bool $enabled): void
    {
        // 只信任登录快照，不能通过表单指定他人工号或任意邮箱。
        $user = $actor->user();
        $email = $user->email() ?: session(CurrentUserService::SESSION_KEY.'.siteUser.email');
        if ($enabled && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['enabled' => '没有可用的公司邮箱，请核对人员信息后重新登录。']);
        }
        DB::transaction(function () use ($enabled, $user, $email) {
            UserSubscription::upsert([[
                'employee_no' => $user->employeeNo(), 'subscription_type' => 'DEVELOPMENT',
                'display_name' => $user->displayName() ?: $user->employeeNo(),
                'email' => $enabled ? $email : null, 'enabled' => $enabled,
            ]], ['subscription_type', 'employee_no'], ['display_name', 'email', 'enabled']);
            // 重新登记也不补发取消前的待发邀请。
            if (! $enabled) {
                DB::table('notification_outbox')->where('notification_type', 'INVITE')
                    ->where('employee_no', $user->employeeNo())->where('status', 'PENDING')
                    ->update(['status' => 'SKIPPED', 'updated_at' => now()]);
            }
        });
    }
}
