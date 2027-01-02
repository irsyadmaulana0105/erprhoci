<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('/uji-alamat', static fn (Request $request) => $request->ip())->middleware('web');
});

it('reads the real address of a visitor forwarded by Tailscale on the server', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
        ->get('/uji-alamat', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertOk()
        ->assertSeeText('203.0.113.7');
});

it('ignores a forwarded address sent by anyone else', function () {
    $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.50'])
        ->get('/uji-alamat', ['X-Forwarded-For' => '203.0.113.7'])
        ->assertOk()
        ->assertSeeText('192.168.1.50');
});
