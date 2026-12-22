<?php

require_once __DIR__.'/../Support/TaskFixtures.php';

use App\Integrations\Payment\PaymentAccount;
use App\Integrations\Payment\PaymentAccountClient;
use App\Integrations\Personnel\PersonnelClient;
use App\Integrations\Personnel\PersonnelUser;
use App\Services\CurrentUserService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    createTaskHallTables();
    $this->withoutVite();
    $this->withSession(taskCreatorSession('test'));
    $this->app->instance(PersonnelClient::class, new class extends PersonnelClient
    {
        public function fetchAll(?string $accessToken = null): array
        {
            return [new PersonnelUser(eibNameCn: '王工', eibNumCn: 'E2', eibEmail: 'owner@example.test')];
        }
    });
    $this->app->instance(PaymentAccountClient::class, new class extends PaymentAccountClient
    {
        public function fetchAll(?string $accessToken = null): array
        {
            return [new PaymentAccount(wbaAccountCode: 'PAY', wbaAccountName: '预算', deptName: '研发部')];
        }
    });
    $this->payload = [
        'assignmentType' => 'BIDDING', 'title' => '报表优化', 'description' => '<p>支持打印</p>',
        'budget' => '1500', 'expectedDelivery' => now()->addWeek()->toDateString(),
        'biddingDeadline' => now()->addDay()->format('Y-m-d\TH:i'),
        'complexity' => 'MEDIUM', 'isUrgent' => false, 'impactScope' => 'COMPANY',
        'paymentAccountId' => 'PAY', 'attachments' => [],
    ];
    // 数组邮件驱动仅捕获本进程邮件，不接触 SMTP。
    config(['mail.default' => 'array']);
});

test('系统名称唯一、目录编辑权限及停用后的事务回滚', function () {
    $row = ['name' => ' TaskHub ', 'owner' => 'E2', 'enabled' => true];
    $this->post('/systems', $row)->assertSessionHasNoErrors();
    $this->post('/systems', ['name' => 'taskhub'] + $row)->assertSessionHasErrors('name');
    $this->post('/tasks', $this->payload)->assertSessionHasErrors('system');
    $this->post('/tasks', ['system' => '1'] + $this->payload)->assertSessionHasNoErrors();
    $this->withSession(['sso_user' => ['employeeNo' => 'E3']])->put('/systems/1', $row)->assertForbidden();
    $this->withSession(['sso_user' => ['employeeNo' => 'E2']])->put('/systems/1', ['enabled' => false] + $row)->assertSessionHasNoErrors();
    $this->post('/tasks', ['system' => '1'] + $this->payload)->assertSessionHasErrors('system');
    expect(DB::table('task')->count())->toBe(1);
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => inertiaVersionForTest()]);
    $this->get('/tasks?system=1')->assertOk()->assertJsonPath('props.tasks.data.0.systemName', 'TaskHub');
    $this->get('/tasks?system=NEW')->assertJsonCount(0, 'props.tasks.data');
    $this->get('/tasks/'.DB::table('task')->value('id'))->assertJsonPath('props.task.systemOwner', '王工');
});

test('开发登记仅限本人，名单仅管理员可见，取消登记即时生效', function () {
    $this->put('/settings/developer', ['enabled' => true])->assertSessionHasErrors('enabled');
    $this->withSession(['sso_user' => ['employeeNo' => 'E1', 'email' => 'one@example.test']])
        ->put('/settings/developer', ['enabled' => true, 'employee_no' => 'E2'])->assertSessionHasNoErrors();
    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => inertiaVersionForTest()]);
    $this->get('/systems')->assertJsonPath('props.developers', null)->assertJsonPath('props.auth.developer', true);
    $this->withSession([CurrentUserService::ROLE_SESSION_KEY => ['TOP']])->get('/systems')
        ->assertJsonPath('props.developers.0.employee_no', 'E1')->assertDontSee('one@example.test');
    $this->put('/settings/developer', ['enabled' => false])->assertSessionHasNoErrors();
    $this->get('/systems')->assertJsonPath('props.auth.developer', false);
});

test('招标按人发送，排除本人、退订及截止任务，重复扫描不补发', function () {
    foreach (['E2', 'E3', 'E4', 'E1'] as $number) {
        $this->withSession(['sso_user' => ['employeeNo' => $number, 'email' => $number.'@example.test']])
            ->put('/settings/developer', ['enabled' => true])->assertSessionHasNoErrors();
    }
    $this->post('/tasks', ['system' => 'NEW'] + $this->payload)->assertSessionHasNoErrors();
    expect(DB::table('notification_outbox')->count())->toBe(3);
    $this->withSession(['sso_user' => ['employeeNo' => 'E4']])->put('/settings/developer', ['enabled' => false]);
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    $messages = Mail::mailer()->getSymfonyTransport()->messages();
    expect($messages)->toHaveCount(2);
    foreach ($messages as $message) {
        expect($message->getOriginalMessage()->getTo())->toHaveCount(1);
        expect($message->getOriginalMessage()->getTo()[0]->getAddress())->toBeIn(['E2@example.test', 'E3@example.test']);
    }
    $this->post('/tasks', ['system' => 'NEW'] + $this->payload)->assertSessionHasNoErrors();
    $this->travel(2)->days();
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    expect(DB::table('notification_outbox')->where('status', 'SENT')->count())->toBe(2)
        ->and(DB::table('notification_outbox')->where('status', 'SKIPPED')->count())->toBe(4);
});

test('直接指派只通知执行人，失败后延迟重试', function () {
    $this->post('/tasks', ['system' => 'OTHER', 'assignmentType' => 'DIRECT', 'ownerEmployeeNo' => 'E2'] + $this->payload)
        ->assertSessionHasNoErrors();
    Mail::shouldReceive('raw')->once()->andThrow(new RuntimeException('模拟 SMTP 失败'));
    Mail::shouldReceive('raw')->once()->andReturn(true);
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    $this->assertDatabaseHas('notification_outbox', ['employee_no' => 'E2', 'attempts' => 1, 'status' => 'PENDING']);
    $this->travel(3)->minutes();
    $this->artisan('taskhub:send-development-notifications')->assertSuccessful();
    $this->assertDatabaseHas('notification_outbox',['attempts' => 2, 'status' => 'SENT']);
});
