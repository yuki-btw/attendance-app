<?php

namespace App\Http\Middleware;

use App\Providers\RouteServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RedirectIfAuthenticated
{
    /**
     * ログイン済みのユーザーを、一般は打刻画面・管理者は勤怠一覧（管理者）へ移動する。
     *
     * @param  Request  $request  リクエスト
     * @param  Closure(Request): (Response)  $next  次の処理
     * @param  string  ...$guards  確認するガード
     * @return Response レスポンス
     */
    public function handle(Request $request, Closure $next, string ...$guards): Response
    {
        $authenticatedUser = collect($guards ?: [null])
            ->map(fn (?string $guard) => Auth::guard($guard)->user())
            ->first(fn ($user): bool => $user !== null);

        if ($authenticatedUser) {
            return $authenticatedUser->isAdmin()
                ? redirect('/admin/attendance/list')
                : redirect(RouteServiceProvider::HOME);
        }

        return $next($request);
    }
}
