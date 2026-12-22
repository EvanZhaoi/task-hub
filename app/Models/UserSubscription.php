<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class UserSubscription extends Model
{
    protected $table = 'user_subscription';

    protected $hidden = ['email'];

    // 自助订阅不是权限角色。
    public static function developers(): Builder
    {
        return self::where('subscription_type', 'DEVELOPMENT')->where('enabled', true);
    }
}
