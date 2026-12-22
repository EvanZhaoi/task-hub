<?php

use App\Services\CurrentUserService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 返回任务发布者的测试 Session，避免完成流程测试重复拼装认证上下文。
 */
function taskCreatorSession(string $accessToken): array
{
    return [
        CurrentUserService::SESSION_KEY => [
            'employeeNo' => 'E10001',
            'displayName' => '任务发布者',
        ],
        CurrentUserService::ROLE_SESSION_KEY => [],
        CurrentUserService::TOKEN_SESSION_KEY => [
            'accessToken' => $accessToken,
            'expiresAt' => now()->addHour()->toISOString(),
        ],
    ];
}

/**
 * 为任务大厅相关测试创建最小 SQLite 表结构。
 *
 * 测试环境不执行正式 MySQL schema.sql，因此只创建 Controller 当前查询和写入会用到的字段。
 */
function createTaskHallTables(): void
{
    // SQLite 内存库在同一测试进程内可能复用连接；创建前先清理，保证测试互不影响。
    foreach (['notification_outbox', 'task_development', 'user_subscription', 'development_system'] as $table) {
        Schema::dropIfExists($table);
    }
    Schema::dropIfExists('task_event');
    Schema::dropIfExists('task_assignee');
    Schema::dropIfExists('attachment_ref');
    Schema::dropIfExists('bid_member');
    Schema::dropIfExists('bid');
    Schema::dropIfExists('task');

    // 这里只创建 TaskController@index 需要的最小字段，不复制完整 schema.sql。
    // 完整数据库设计仍以 database/schema.sql 为准。
    Schema::create('task', function (Blueprint $table): void {
        $table->string('business_type')->default('DEVELOPMENT');
        $table->unsignedBigInteger('id')->primary();
        $table->string('title', 200);
        $table->longText('description')->nullable();
        $table->string('payment_account_id', 64);
        $table->json('payment_account_snapshot')->nullable();
        $table->decimal('budget', 18, 2);
        $table->decimal('final_amount', 18, 2)->nullable();
        $table->date('expected_delivery');
        $table->date('final_delivery')->nullable();
        $table->timestamp('bidding_deadline')->nullable();
        $table->string('status', 20);
        $table->string('assignment_type', 20);
        $table->string('complexity', 20);
        // 是否紧急与复杂度独立，默认 false 兼容普通历史任务。
        $table->boolean('is_urgent')->default(false);
        $table->string('impact_scope', 20)->default('DEPARTMENT');
        $table->string('created_by', 32);
        $table->json('created_by_snapshot')->nullable();
        $table->unsignedBigInteger('assigned_bid_id')->nullable();
        $table->string('primary_assignee_id', 32)->nullable();
        $table->bigInteger('version')->default(0);
        $table->timestamp('completed_at')->nullable();
        $table->timestamps();
        $table->string('updated_by', 32)->nullable();
    });

    // bid 表只需要支持 active_bid_count 和 PENDING_SELECTION 的 whereHas 查询。
    DB::unprepared(<<<'SQL'
CREATE TABLE development_system (
  id INTEGER PRIMARY KEY,
  name VARCHAR(100) COLLATE NOCASE NOT NULL UNIQUE,
  owner_employee_no VARCHAR(32) NOT NULL,
  owner_name VARCHAR(120) NOT NULL,
  owner_department VARCHAR(512) NULL,
  created_by VARCHAR(32) NOT NULL,
  enabled BOOLEAN NOT NULL DEFAULT TRUE,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL
);

CREATE TABLE task_development (
  task_id BIGINT UNSIGNED PRIMARY KEY,
  system_id BIGINT UNSIGNED NULL,
  system_type VARCHAR(16) NOT NULL,
  system_name_snapshot VARCHAR(100) NOT NULL,
  FOREIGN KEY (task_id) REFERENCES task(id),
  FOREIGN KEY (system_id) REFERENCES development_system(id)
);

CREATE TABLE user_subscription (
  id INTEGER PRIMARY KEY,
  employee_no VARCHAR(32) NOT NULL,
  subscription_type VARCHAR(32) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NULL,
  enabled BOOLEAN NOT NULL DEFAULT FALSE,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE (subscription_type, employee_no)
);

CREATE TABLE notification_outbox (
  id INTEGER PRIMARY KEY,
  task_id BIGINT UNSIGNED NOT NULL,
  notification_type VARCHAR(32) NOT NULL,
  employee_no VARCHAR(32) NOT NULL,
  email VARCHAR(254) NULL,
  status VARCHAR(16) NOT NULL DEFAULT 'PENDING',
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  UNIQUE (task_id, notification_type, employee_no),
  FOREIGN KEY (task_id) REFERENCES task(id)
);
SQL);

    Schema::create('bid', function (Blueprint $table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->unsignedBigInteger('task_id');
        $table->decimal('amount', 18, 2);
        $table->date('delivery_date');
        $table->text('proposal')->nullable();
        $table->string('status', 20);
        $table->integer('revision_no')->default(1);
        $table->string('active_key', 160)->nullable();
        $table->timestamp('withdrawn_at')->nullable();
        $table->timestamps();
    });

    Schema::create('bid_member', function (Blueprint $table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->unsignedBigInteger('bid_id');
        $table->string('user_id', 32);
        $table->string('role', 20);
        $table->timestamp('created_at')->nullable();
    });

    Schema::create('task_assignee', function (Blueprint $table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->unsignedBigInteger('task_id');
        $table->string('user_id', 32);
        $table->string('role', 20);
        $table->timestamp('created_at')->nullable();
    });

    Schema::create('attachment_ref', function (Blueprint $table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->string('owner_type', 30);
        $table->unsignedBigInteger('owner_id');
        $table->string('attachment_id', 128);
        $table->string('attachment_name', 255);
        $table->string('uploaded_by', 32);
        $table->timestamp('created_at')->nullable();
    });

    Schema::create('task_event', function (Blueprint $table): void {
        $table->unsignedBigInteger('id')->primary();
        $table->unsignedBigInteger('task_id');
        $table->string('event_type', 40);
        $table->string('operator_id', 32)->nullable();
        $table->string('operator_name', 100)->nullable();
        $table->string('from_status', 20)->nullable();
        $table->string('to_status', 20)->nullable();
        $table->string('related_type', 30)->nullable();
        $table->unsignedBigInteger('related_id')->nullable();
        $table->json('event_data')->nullable();
        $table->string('remark', 500)->nullable();
        $table->timestamp('created_at')->nullable();
    });
}

/**
 * 获取测试请求使用的 Inertia 资源版本。
 *
 * 如果本地存在 Vite build manifest，就返回真实版本；否则返回空字符串配合 withoutVite 使用。
 */
function inertiaVersionForTest(): string
{
    $manifest = public_path('build/manifest.json');

    // 如果本地存在 build manifest，就用 Inertia 的真实版本算法；否则返回空字符串配合 withoutVite。
    return file_exists($manifest) ? hash_file('xxh128', $manifest) : '';
}
