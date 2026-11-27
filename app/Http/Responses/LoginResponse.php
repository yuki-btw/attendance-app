<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;

class LoginResponse implements LoginResponseContract
{
    /**
     * 管理者は勤怠一覧（管理者）へ、一般ユーザーは打刻画面へ移動する。
     * メール認証が済んでいない一般ユーザーはメール認証誘導画面へ移動する。
     *
     * @param  Request  $request
     * @return RedirectResponse リダイレクト
     */
    public function toResponse($request): RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect('/admin/attendance/list');
        }

        return $user->hasVerifiedEmail()
            ? redirect('/attendance')
            : redirect('/email/verify');
    }
}
