<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaskDevelopment extends Model
{
    protected $table = 'task_development';

    protected $primaryKey = 'task_id';

    public $incrementing = false;

    public $timestamps = false;

    public function system(): BelongsTo
    {
        return $this->belongsTo(DevelopmentSystem::class);
    }

    // 四个列表共享筛选规则，旧任务没有扩展行。
    public static function filter(Builder $query, string $value, string $column = 'task.id'): void
    {
        if ($value === '') {
            return;
        }
        $ids = self::query()->select('task_id');
        if ($value === 'UNSET') {
            $query->whereNotIn($column, $ids);

            return;
        }
        $query->whereIn($column, $ids->where(ctype_digit($value) ? 'system_id' : 'system_type', $value));
    }
}
