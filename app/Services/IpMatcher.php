<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\IpUtils;

class IpMatcher
{
    public function isCidr(string $cidr): bool
    {
        return $this->normalize($cidr) !== null;
    }

    public function normalize(string $cidr): ?string
    {
        [$address, $prefix] = array_pad(explode('/', $cidr, 2), 2, null);
        if (! filter_var($address, FILTER_VALIDATE_IP)) {
            return null;
        }

        $packed = inet_pton($address);
        $max = strlen($packed) * 8;
        if ($prefix !== null && (! ctype_digit($prefix) || (int) $prefix > $max)) {
            return null;
        }

        return inet_ntop($packed).'/'.($prefix === null ? $max : (int) $prefix);
    }

    public function matches(string $ip, iterable $ranges): bool
    {
        foreach ($ranges as $cidr) {
            $range = $this->normalize($cidr);
            if ($range !== null && IpUtils::checkIp($ip, $range)) {
                return true;
            }
        }

        return false;
    }
}
