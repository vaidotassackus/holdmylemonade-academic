<?php

namespace App\Support\WebAuthn;

use Illuminate\Validation\ValidationException;

class CborDecoder
{
    public function decode(string $binary)
    {
        $offset = 0;
        $value = $this->decodeFromOffset($binary, $offset);
        if ($offset !== strlen($binary)) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        return $value;
    }

    public function decodeFromOffset(string $binary, int &$offset)
    {
        if (! isset($binary[$offset])) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $initial = ord($binary[$offset++]);
        $majorType = $initial >> 5;
        $additional = $initial & 0x1F;

        if ($additional === 31) {
            $this->throwInvalid('Unsupported passkey payload.');
        }

        return match ($majorType) {
            0 => $this->readLength($binary, $offset, $additional),
            1 => -1 - $this->readLength($binary, $offset, $additional),
            2 => $this->readBytes($binary, $offset, $this->readLength($binary, $offset, $additional)),
            3 => $this->readText($binary, $offset, $this->readLength($binary, $offset, $additional)),
            4 => $this->readArray($binary, $offset, $this->readLength($binary, $offset, $additional)),
            5 => $this->readMap($binary, $offset, $this->readLength($binary, $offset, $additional)),
            6 => $this->decodeFromOffset($binary, $offset), // Ignore tags, decode wrapped value
            7 => $this->readSimple($binary, $offset, $additional),
            default => $this->throwInvalid('Unsupported passkey payload.'),
        };
    }

    protected function readLength(string $binary, int &$offset, int $additional): int
    {
        if ($additional < 24) {
            return $additional;
        }

        return match ($additional) {
            24 => $this->readUnsigned($binary, $offset, 1),
            25 => $this->readUnsigned($binary, $offset, 2),
            26 => $this->readUnsigned($binary, $offset, 4),
            27 => $this->readUnsigned($binary, $offset, 8),
            default => $this->throwInvalid('Unsupported passkey payload.'),
        };
    }

    protected function readUnsigned(string $binary, int &$offset, int $bytes): int
    {
        $chunk = substr($binary, $offset, $bytes);
        if (strlen($chunk) !== $bytes) {
            $this->throwInvalid('Invalid passkey payload.');
        }
        $offset += $bytes;

        return match ($bytes) {
            1 => ord($chunk),
            2 => unpack('n', $chunk)[1],
            4 => unpack('N', $chunk)[1],
            8 => $this->readUint64($chunk),
            default => $this->throwInvalid('Invalid passkey payload.'),
        };
    }

    protected function readUint64(string $chunk): int
    {
        $parts = unpack('Nhigh/Nlow', $chunk);
        $high = (int) ($parts['high'] ?? 0);
        $low = (int) ($parts['low'] ?? 0);

        // Keep decoder safe for values that would overflow a signed 64-bit int.
        if ($high > 0x7FFFFFFF) {
            $this->throwInvalid('Unsupported passkey payload.');
        }

        return ($high << 32) | $low;
    }

    protected function readBytes(string $binary, int &$offset, int $length): string
    {
        $chunk = substr($binary, $offset, $length);
        if (strlen($chunk) !== $length) {
            $this->throwInvalid('Invalid passkey payload.');
        }

        $offset += $length;

        return $chunk;
    }

    protected function readText(string $binary, int &$offset, int $length): string
    {
        return $this->readBytes($binary, $offset, $length);
    }

    protected function readArray(string $binary, int &$offset, int $count): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $items[] = $this->decodeFromOffset($binary, $offset);
        }

        return $items;
    }

    protected function readMap(string $binary, int &$offset, int $count): array
    {
        $items = [];
        for ($i = 0; $i < $count; $i++) {
            $key = $this->decodeFromOffset($binary, $offset);
            $value = $this->decodeFromOffset($binary, $offset);
            $items[$key] = $value;
        }

        return $items;
    }

    protected function readSimple(string $binary, int &$offset, int $additional)
    {
        return match ($additional) {
            20 => false,
            21 => true,
            22, 23 => null,
            24 => $this->readUnsigned($binary, $offset, 1),
            default => $this->throwInvalid('Unsupported passkey payload.'),
        };
    }

    protected function throwInvalid(string $message)
    {
        throw ValidationException::withMessages([
            'passkey' => [$message],
        ]);
    }
}
