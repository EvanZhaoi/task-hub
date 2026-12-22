<?php

namespace App\Services;

use App\Integrations\Personnel\PersonnelClient;
use App\Integrations\Personnel\PersonnelException;
use App\Models\DevelopmentSystem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class SaveDevelopmentSystemService
{
    public function __construct(private PersonnelClient $people) {}

    public function execute(CurrentUserService $actor, array $data, ?DevelopmentSystem $system): void
    {
        $system ??= new DevelopmentSystem;
        abort_if($system->exists && ! $system->editableBy($actor), 403);

        // 只信任目录中的姓名和部门。旧 Owner 离职后仍允许停用原记录。
        if ($system->owner_employee_no !== $data['owner']) {
            try {
                $owner = $this->people->findByEmployeeNo($data['owner'], $actor->accessToken());
            } catch (PersonnelException) {
                throw ValidationException::withMessages(['owner' => '人员目录暂不可用，请稍后重试。']);
            }
            if (! $owner) {
                throw ValidationException::withMessages(['owner' => '未找到该人员，请重新选择。']);
            }
            $system->owner_employee_no = $owner->employeeNo();
            $system->owner_name = $owner->displayName() ?: $owner->employeeNo();
            $system->owner_department = $owner->departmentName();
        }
        $system->created_by ??= $actor->employeeNo();
        $system->name = $data['name'];
        $system->enabled = $data['enabled'];
        try {
            $system->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => '该系统已登记，请勿重复添加。']);
        }
    }
}
