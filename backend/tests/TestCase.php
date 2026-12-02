<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    /**
     * SPA-style JSON request with Origin so Sanctum treats it as stateful.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $headers
     */
    protected function spaJson(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $headers = array_merge([
            'Origin' => 'http://127.0.0.1:3000',
            'Referer' => 'http://127.0.0.1:3000',
            'Accept' => 'application/json',
        ], $headers);

        return $this->withHeaders($headers)->json($method, $uri, $data);
    }
}
