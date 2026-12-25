<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class StatusController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'token' => config('api.runtime_token'),
            'boot_id' => $this->bootId(),
        ]);
    }

    private function bootId(): ?string
    {
        $path = '/proc/sys/kernel/random/boot_id';

        if (! is_readable($path)) {
            return null;
        }

        $bootId = trim((string) @file_get_contents($path));

        return $bootId !== '' ? $bootId : null;
    }
}
