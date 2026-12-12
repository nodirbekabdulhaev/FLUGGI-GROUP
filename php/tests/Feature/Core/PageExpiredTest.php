<?php

namespace Tests\Feature\Core;

use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** 419 «Page expired»: вместо тупика — возврат с сообщением (вошедшему) или на страницу входа (без сеанса). */
class PageExpiredTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::middleware('web')->post('/_expired-test', fn () => throw new TokenMismatchException);
    }

    public function test_logged_in_user_returns_to_the_form_with_a_message(): void
    {
        $this->actingAsUser($this->user('CEO'));
        $this->from('/dashboard')->post('/_expired-test', ['title' => 'Test', 'password' => 'secret'])
            ->assertRedirect('/dashboard')->assertSessionHas('error', t('auth.pageExpired'))->assertSessionHas('_old_input.title', 'Test')->assertSessionMissing('_old_input.password');
    }

    public function test_guest_goes_to_login_and_json_gets_419(): void
    {
        $this->post('/_expired-test')->assertRedirect('/login')->assertSessionHas('error', t('auth.sessionExpired'));
        $this->postJson('/_expired-test')->assertStatus(419)->assertJson(['message' => t('auth.pageExpired')]);
    }
}
