<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ForceJsonResponse
{
    /**
     * API では Accept ヘッダーが無くても JSON を返す（バリデーション・認証・例外を JSON にするため）。
     *
     * @param  Closure(Request): (Response)  $next
     * @param  Request  $request  リクエスト
     * @return Response レスポンス
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
