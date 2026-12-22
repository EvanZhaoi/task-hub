<?php

namespace App\Models;

use App\Integrations\Personnel\PersonnelUser;
use App\Services\CurrentUserService;
use Illuminate\Database\Eloquent\Model;

class DevelopmentSystem extends Model
{
    protected $table = 'development_system';

    protected $casts = ['enabled' => 'boolean'];

    // Owner 来自本据点目录，工号可能比 SSO 工号少前导零。
    public function editableBy(CurrentUserService $actor): bool
    {
        return $actor->hasRole('TOP') || $actor->employeeNo() === $this->created_by
            || PersonnelUser::normalizeEmployeeNo($actor->employeeNo()) === $this->owner_employee_no;
    }

    public static function options(): array
    {
        // 停用项仍可查询历史任务，但不能用于新发布。
        return self::orderBy('name')->get(['id', 'name', 'enabled'])->map(fn ($row) => [
            'value' => (string) $row->id, 'label' => $row->name, 'disabled' => ! $row->enabled,
        ])->all();
    }
}
