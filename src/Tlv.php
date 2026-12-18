<?php

declare(strict_types=1);

namespace Hashim\Zatca;

use InvalidArgumentException;

/**
 * Minimal Tag-Length-Value codec as used by ZATCA invoice QR codes.
 * Tag and length are each a single byte, so a value can be at most 255 bytes.
 */
final class Tlv
{
    /** @param array<int,string> $fields tag => value */
    public static function encode(array $fields): string
    {
        $out = '';
        foreach ($fields as $tag => $value) {
            if (!is_int($tag) || $tag < 1 || $tag > 255) {
                throw new InvalidArgumentException("TLV tag must be an integer between 1 and 255, got {$tag}.");
            }
            $length = strlen($value); // bytes, not characters (Arabic is multi-byte in UTF-8)
            if ($length > 255) {
                throw new InvalidArgumentException("TLV value for tag {$tag} is {$length} bytes; the maximum is 255.");
            }
            $out .= chr($tag) . chr($length) . $value;
        }

        return $out;
    }

    /** @return array<int,string> tag => value */
    public static function decode(string $binary): array
    {
        $fields = [];
        $pos = 0;
        $total = strlen($binary);

        while ($pos < $total) {
            if ($pos + 2 > $total) {
                throw new InvalidArgumentException('Malformed TLV: truncated tag/length header.');
            }
            $tag = ord($binary[$pos]);
            $length = ord($binary[$pos + 1]);
            $pos += 2;

            if ($pos + $length > $total) {
                throw new InvalidArgumentException("Malformed TLV: tag {$tag} declares {$length} bytes but fewer remain.");
            }
            $fields[$tag] = substr($binary, $pos, $length);
            $pos += $length;
        }

        return $fields;
    }
}
