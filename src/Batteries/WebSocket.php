<?php
declare(strict_types=1);

namespace DjongPHP\Batteries;

use InvalidArgumentException;

/**
 * Zero-dependency RFC 6455 WebSocket handshake and frame encoder/decoder.
 */
final class WebSocket
{
    public const GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';

    public const OPCODE_CONTINUATION = 0x0;
    public const OPCODE_TEXT = 0x1;
    public const OPCODE_BINARY = 0x2;
    public const OPCODE_CLOSE = 0x8;
    public const OPCODE_PING = 0x9;
    public const OPCODE_PONG = 0xA;

    /**
     * Computes the RFC 6455 `Sec-WebSocket-Accept` header value from a client's `Sec-WebSocket-Key`.
     */
    public static function computeAcceptKey(string $key): string
    {
        return base64_encode(sha1(trim($key) . self::GUID, true));
    }

    /**
     * Builds a raw HTTP/1.1 101 Switching Protocols handshake response.
     */
    public static function handshakeResponse(string $clientKey, ?string $protocol = null): string
    {
        $accept = self::computeAcceptKey($clientKey);
        $lines = [
            'HTTP/1.1 101 Switching Protocols',
            'Upgrade: websocket',
            'Connection: Upgrade',
            "Sec-WebSocket-Accept: {$accept}",
        ];
        if ($protocol !== null && $protocol !== '') {
            $lines[] = "Sec-WebSocket-Protocol: {$protocol}";
        }
        return implode("\r\n", $lines) . "\r\n\r\n";
    }

    /**
     * Encodes a payload into an RFC 6455 WebSocket frame (supports small, 16-bit, and 64-bit lengths, masked or unmasked).
     */
    public static function encodeFrame(
        string $payload,
        int $opcode = self::OPCODE_TEXT,
        bool $fin = true,
        bool $masked = false,
        ?string $maskKey = null,
    ): string {
        $b0 = ($fin ? 0x80 : 0x00) | ($opcode & 0x0F);
        $len = strlen($payload);
        $maskBit = $masked ? 0x80 : 0x00;

        if ($len < 126) {
            $header = chr($b0) . chr($maskBit | $len);
        } elseif ($len <= 65535) {
            $header = chr($b0) . chr($maskBit | 126) . pack('n', $len);
        } else {
            $header = chr($b0) . chr($maskBit | 127) . pack('J', $len);
        }

        if (!$masked) {
            return $header . $payload;
        }

        $mask = ($maskKey !== null && strlen($maskKey) === 4) ? $maskKey : random_bytes(4);
        $maskedPayload = self::applyMask($payload, $mask);

        return $header . $mask . $maskedPayload;
    }

    /**
     * Decodes an RFC 6455 WebSocket frame (both masked client frames and unmasked server frames).
     *
     * @return array{fin: bool, opcode: int, masked: bool, length: int, payload: string, bytesConsumed: int}
     */
    public static function decodeFrame(string $bytes): array
    {
        $total = strlen($bytes);
        if ($total < 2) {
            throw new InvalidArgumentException('WebSocket frame too short.');
        }

        $b0 = ord($bytes[0]);
        $b1 = ord($bytes[1]);

        $fin = ($b0 & 0x80) !== 0;
        $opcode = $b0 & 0x0F;
        $masked = ($b1 & 0x80) !== 0;
        $len = $b1 & 0x7F;
        $offset = 2;

        if ($len === 126) {
            if ($total < 4) {
                throw new InvalidArgumentException('Truncated 16-bit WebSocket payload length.');
            }
            $unpacked = unpack('nlen', substr($bytes, 2, 2));
            $len = (int) $unpacked['len'];
            $offset = 4;
        } elseif ($len === 127) {
            if ($total < 10) {
                throw new InvalidArgumentException('Truncated 64-bit WebSocket payload length.');
            }
            $unpacked = unpack('Jlen', substr($bytes, 2, 8));
            $len = (int) $unpacked['len'];
            $offset = 10;
        }

        $mask = '';
        if ($masked) {
            if ($total < $offset + 4) {
                throw new InvalidArgumentException('Truncated WebSocket masking key.');
            }
            $mask = substr($bytes, $offset, 4);
            $offset += 4;
        }

        if ($total < $offset + $len) {
            throw new InvalidArgumentException('Truncated WebSocket frame payload.');
        }

        $payload = substr($bytes, $offset, $len);
        if ($masked) {
            $payload = self::applyMask($payload, $mask);
        }

        return [
            'fin' => $fin,
            'opcode' => $opcode,
            'masked' => $masked,
            'length' => $len,
            'payload' => $payload,
            'bytesConsumed' => $offset + $len,
        ];
    }

    /**
     * Applies or removes the 4-byte RFC 6455 XOR masking key across payload bytes.
     */
    private static function applyMask(string $data, string $mask): string
    {
        $len = strlen($data);
        $out = '';
        for ($i = 0; $i < $len; $i++) {
            $out .= chr(ord($data[$i]) ^ ord($mask[$i % 4]));
        }
        return $out;
    }
}
