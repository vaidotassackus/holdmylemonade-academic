<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ExtensionConnectController extends Controller
{
    private const CONNECT_CACHE_PREFIX = 'extension_connect:';

    private const CONNECT_TTL_MINUTES = 10;

    public function show(Request $request)
    {
        $state = (string) $request->query('state', '');
        $result = (string) $request->query('result', '');
        $extensionId = (string) $request->query('ext_id', '');

        $status = 'invalid';
        $record = null;
        if ($this->isValidState($state)) {
            $record = Cache::get($this->connectKey($state));
            if (is_array($record)) {
                $status = (string) ($record['status'] ?? 'pending');
            } else {
                $status = 'expired';
            }
        }

        return response()->view('extension/connect', [
            'appName' => config('app.name', 'Hold My Lemonade'),
            'state' => $state,
            'status' => $status,
            'result' => $result,
            'extensionId' => $this->isValidExtensionId($extensionId) ? $extensionId : '',
            'expiresAt' => $record['expires_at'] ?? null,
            'userName' => (string) ($request->user()?->name ?? ''),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function approve(Request $request)
    {
        $request->validate([
            'state' => ['required', 'string', 'size:64', 'alpha_num'],
            'ext_id' => ['nullable', 'string', 'size:32', 'regex:/^[a-p]+$/'],
        ]);

        $state = (string) $request->input('state');
        $extensionId = (string) $request->input('ext_id', '');
        $validExtensionId = $this->isValidExtensionId($extensionId) ? $extensionId : '';
        $key = $this->connectKey($state);
        $response = Cache::lock($key.':lock', 30)->get(
            fn () => $this->approveConnection($request, $state, $validExtensionId)
        );

        return ($response ?: redirect()->route('extension.connect.show', [
            'state' => $state, 'result' => 'pending', 'ext_id' => $validExtensionId,
        ]))->header('Cache-Control', 'private, no-store');
    }

    private function approveConnection(Request $request, string $state, string $validExtensionId)
    {
        $key = $this->connectKey($state);
        $record = Cache::get($key);

        if (! is_array($record)) {
            return redirect()->route('extension.connect.show', [
                'state' => $state,
                'result' => 'expired',
                'ext_id' => $validExtensionId,
            ]);
        }

        $status = (string) ($record['status'] ?? 'pending');
        if ($status !== 'pending') {
            return redirect()->route('extension.connect.show', [
                'state' => $state,
                'result' => $status === 'approved' && (int) ($record['user_id'] ?? 0) === (int) $request->user()->id
                    ? 'approved' : ($status === 'consumed' ? 'consumed' : 'invalid'),
                'ext_id' => $validExtensionId,
            ]);
        }

        $record['status'] = 'approved';
        $record['user_id'] = (int) $request->user()->id;
        $record['approved_at'] = now()->toIso8601String();

        $ttl = $this->resolveTtlFromRecord($record);
        Cache::put($key, $record, $ttl);

        return redirect()->route('extension.connect.show', [
            'state' => $state,
            'result' => 'approved',
            'ext_id' => $validExtensionId,
        ]);
    }

    private function connectKey(string $state): string
    {
        return self::CONNECT_CACHE_PREFIX.$state;
    }

    private function isValidState(string $state): bool
    {
        return strlen($state) === 64 && ctype_alnum($state);
    }

    private function isValidExtensionId(string $extensionId): bool
    {
        return strlen($extensionId) === 32 && preg_match('/^[a-p]+$/', $extensionId) === 1;
    }

    private function resolveTtlFromRecord(array $record): \DateTimeInterface
    {
        $fallback = now()->addMinutes(self::CONNECT_TTL_MINUTES);
        $expiresAt = $record['expires_at'] ?? null;
        if (! is_string($expiresAt) || trim($expiresAt) === '') {
            return $fallback;
        }

        try {
            $parsed = CarbonImmutable::parse($expiresAt);
            if ($parsed->isFuture()) {
                return $parsed;
            }
        } catch (\Throwable $e) {
        }

        return $fallback;
    }
}
