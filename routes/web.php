<?php

use App\Http\Controllers\DevelopmentSystemController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\AssignedTaskController;
use App\Http\Controllers\AttachmentController;
use App\Http\Controllers\BidController;
use App\Http\Controllers\MyBidController;
use App\Http\Controllers\PublishedTaskController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\TaskCompletionController;
use App\Http\Controllers\TaskController;
use App\Http\Middleware\EnsureSsoAuthenticated;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// 首页只用于验证 Laravel + Inertia + React 应用壳是否正常。
// 真正业务入口目前是 /tasks。
Route::get('/', function () {
    return Inertia::render('Welcome', [
        // 通过 props 把 Laravel 配置传给 React 页面。
        'appName' => config('app.name'),
    ]);
})->name('home');

// 登录入口：浏览器跳转到公司 SSO。
Route::get('/login', [SsoController::class, 'redirect'])->name('sso.login');
// SSO 授权码回调路径可配置，Laravel 后端会在这里用 code 换 access_token 并建立 Session。
Route::get(config('sso.callback_path', '/sso/callback'), [SsoController::class, 'callback'])->name('sso.callback');
// 退出必须走原生 POST 表单，避免 Inertia Ajax 跟随外部 SSO 302 造成 CORS。
Route::post('/logout', [SsoController::class, 'logout'])->name('sso.logout');

// 业务页面统一受 SSO Session 保护；未登录时会被 EnsureSsoAuthenticated 重定向到 /login。
Route::middleware(EnsureSsoAuthenticated::class)->group(function (): void {
    Route::get('/systems', [DevelopmentSystemController::class, 'index']);
    Route::post('/systems', [DevelopmentSystemController::class, 'save']);
    Route::put('/systems/{system}', [DevelopmentSystemController::class, 'save'])->whereNumber('system');
    Route::put('/settings/developer', SubscriptionController::class);
    Route::get('/tasks', [TaskController::class, 'index'])->name('tasks.index');
    // “我的任务”菜单直接进入三个独立工作页面，不增加只负责二次跳转的中间页。
    Route::get('/my-tasks/published', PublishedTaskController::class)->name('my-tasks.published');
    Route::get('/my-tasks/bids', MyBidController::class)->name('my-tasks.bids');
    Route::get('/my-tasks/assignments', AssignedTaskController::class)->name('my-tasks.assignments');
    // 发布任务在任务大厅模态框内提交，不单独创建 /tasks/create 页面。
    Route::post('/tasks', [TaskController::class, 'store'])->name('tasks.store');
    // 任务详情页承载投标、选标、交付、事件时间线等后续业务动作。
    Route::get('/tasks/{task}', [TaskController::class, 'show'])->name('tasks.show');
    // Phase 1 由发布者确认进行中的任务完成；状态、版本和事件由 CompleteTaskService 事务处理。
    Route::post('/tasks/{task}/complete', TaskCompletionController::class)->name('tasks.complete');
    // 投标在任务详情页模态框内提交，完整事务由 PlaceBidService 控制。
    Route::post('/tasks/{task}/bids', [BidController::class, 'store'])->name('tasks.bids.store');
    // 只有主投标人可以在截止前撤回 ACTIVE 投标，撤回事务由 WithdrawBidService 控制。
    Route::post('/tasks/{task}/bids/{bid}/withdraw', [BidController::class, 'withdraw'])->name('tasks.bids.withdraw');
    // 发布者选标会更新任务、全部 ACTIVE 投标、执行成员和事件，完整事务由 SelectBidService 控制。
    Route::post('/tasks/{task}/bids/{bid}/accept', [BidController::class, 'accept'])->name('tasks.bids.accept');
    // 附件先上传到 TaskHub 后端，再由后端携带当前登录 accessToken 转传到总部文件服务。
    Route::post('/attachments/upload', [AttachmentController::class, 'upload'])->name('attachments.upload');
});
