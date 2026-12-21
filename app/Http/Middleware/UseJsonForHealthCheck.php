<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class UseJsonForHealthCheck
{
    // 沿用 Laravel 的健康诊断和状态码，避免浏览器加载默认页面的外网字体及脚本。
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('up')) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }
}
