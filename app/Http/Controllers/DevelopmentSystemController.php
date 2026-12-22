<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveSystemRequest;
use App\Integrations\Personnel\PersonnelClient;
use App\Integrations\Personnel\PersonnelException;
use App\Models\DevelopmentSystem;
use App\Models\UserSubscription;
use App\Services\CurrentUserService;
use App\Services\SaveDevelopmentSystemService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DevelopmentSystemController extends Controller
{
    public function index(CurrentUserService $actor, PersonnelClient $personnel): Response
    {
        try {
            $people = collect($personnel->fetchAll($actor->accessToken()))->map(fn ($p) => [
                'value' => $p->employeeNo(), 'label' => ($p->displayName() ?: '未命名').' · '.$p->employeeNo(),
            ]);
        } catch (PersonnelException) {
            $people = [];
        }

        return Inertia::render('Systems/Index', [
            'people' => $people,
            'systems' => DevelopmentSystem::orderBy('name')->get()->map(fn ($row) => [
                'id' => (string) $row->id, 'name' => $row->name, 'owner' => $row->owner_employee_no,
                'ownerName' => $row->owner_name, 'department' => $row->owner_department,
                'enabled' => $row->enabled, 'editable' => $row->editableBy($actor),
            ]),
            // 普通用户不下发订阅名单，管理员也不需要邮箱。
            'developers' => $actor->hasRole('TOP')
                ? UserSubscription::developers()->orderBy('display_name')->get(['employee_no', 'display_name']) : null,
        ]);
    }

    public function save(SaveSystemRequest $request, CurrentUserService $actor, SaveDevelopmentSystemService $service, ?DevelopmentSystem $system = null): RedirectResponse
    {
        $service->execute($actor, $request->validated(), $system);

        return back()->with('success', '系统信息已保存。');
    }
}
