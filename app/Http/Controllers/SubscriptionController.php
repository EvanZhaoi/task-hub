<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateSubscriptionRequest;
use App\Services\CurrentUserService;
use App\Services\UpdateDeveloperSubscriptionService;
use Illuminate\Http\RedirectResponse;

class SubscriptionController extends Controller
{
    public function __invoke(UpdateSubscriptionRequest $request, CurrentUserService $actor, UpdateDeveloperSubscriptionService $service): RedirectResponse
    {
        $service->execute($actor, $request->boolean('enabled'));

        return back()->with('success', '个人设置已保存。');
    }
}
