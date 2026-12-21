<?php

use Illuminate\Foundation\Events\DiagnosingHealth;
use Illuminate\Support\Facades\Event;

it('浏览器访问健康检查时只返回 JSON，不加载外部资源', function () {
    $this->get('/up', ['Accept' => 'text/html'])
        ->assertOk()
        ->assertExactJson(['status' => 'up']);
});

it('健康诊断失败仍返回 500，且不暴露异常内容', function () {
    config(['app.debug' => false]);
    Event::listen(DiagnosingHealth::class, function () {
        throw new RuntimeException('诊断失败');
    });

    $this->get('/up')
        ->assertStatus(500)
        ->assertExactJson(['status' => 'down']);
});
