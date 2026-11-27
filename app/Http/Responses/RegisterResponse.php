<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Fortify\Contracts\RegisterResponse as RegisterResponseContract;

class RegisterResponse implements RegisterResponseContract
{
    /**
     * 会員登録後はメール認証誘導画面へ移動する。
     *
     * @param  Request  $request
     * @return RedirectResponse リダイレクト
     */
    public function toResponse($request): RedirectResponse
    {
        return redirect('/email/verify');
    }
}
