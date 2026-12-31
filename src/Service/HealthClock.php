<?php

namespace ControleOnline\Service;

/**
 * DATETIME columns keep no offset and the API changes PHP's default timezone per user
 * (TimezoneService), so health instants are always stored in UTC and read back as UTC.
 * Clients must send the offset, otherwise the instant is ambiguous.
 */
final class HealthClock
{
    private const ISO = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,9})?)?(Z|[+-]\d{2}:?\d{2})$/';

    public static function parse(mixed $value, string $field): \DateTimeImmutable
    {
        if (!is_string($value) || !preg_match(self::ISO, $value)) {
            throw new \InvalidArgumentException(sprintf('%s must be an ISO-8601 date with timezone offset', $field));
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new \InvalidArgumentException(sprintf('%s is not a valid date', $field));
        }

        return self::normalize($date, $field);
    }

    public static function normalize(\DateTimeImmutable $date, string $field): \DateTimeImmutable
    {
        if ($date < new \DateTimeImmutable('2000-01-01') || $date > new \DateTimeImmutable('+1 day')) {
            throw new \InvalidArgumentException(sprintf('%s is out of range', $field));
        }

        return self::toStorage($date);
    }

    public static function toStorage(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return $date->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * Doctrine hydrates the stored wall clock with the current default timezone; it is UTC.
     */
    public static function fromStorage(\DateTimeImmutable $date): \DateTimeImmutable
    {
        return new \DateTimeImmutable($date->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }

    public static function timezone(mixed $name): \DateTimeZone
    {
        if ($name === null || $name === '') {
            return new \DateTimeZone(date_default_timezone_get());
        }

        if (!is_string($name) || !in_array($name, \DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC), true)) {
            throw new \InvalidArgumentException('tz must be an IANA timezone, like America/Sao_Paulo');
        }

        return new \DateTimeZone($name);
    }
}
