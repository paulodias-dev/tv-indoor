<?php

namespace App\Support;

use DateTimeInterface;

final class AccessHours
{
    // Dia ISO 1..7. Fim exclusivo. null = sem restrição; [] = nenhuma janela.
    public static function intervals(?array $windows): array
    {
        if ($windows === null) {
            return [[0, 10080]];
        }
        $result = [];
        foreach ($windows as $window) {
            $start = self::minute($window['start']);
            $end = self::minute($window['end']);
            $base = ($window['day'] - 1) * 1440;
            if ($end <= $start) {
                $end += 1440;
            }
            $a = $base + $start;
            $b = $base + $end;
            $result[] = [$a, min($b, 10080)];
            if ($b > 10080) {
                $result[] = [0, $b - 10080];
            }
        }
        usort($result, fn ($a, $b) => $a[0] <=> $b[0]);
        $merged = [];
        foreach ($result as [$a, $b]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $a <= $merged[$last][1]) {
                $merged[$last][1] = max($merged[$last][1], $b);
            } else {
                $merged[] = [$a, $b];
            }
        }

        return $merged;
    }

    private static function minute(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $hour * 60 + $minute;
    }

    public static function allows(?array $windows, DateTimeInterface $now): bool
    {
        $minute = ((int) $now->format('N') - 1) * 1440 + (int) $now->format('G') * 60 + (int) $now->format('i');
        foreach (self::intervals($windows) as [$start, $end]) {
            if ($minute >= $start && $minute < $end) {
                return true;
            }
        }

        return false;
    }

    public static function contains(?array $owner, ?array $proposed): bool
    {
        foreach (self::intervals($proposed) as [$start, $end]) {
            $covered = false;
            foreach (self::intervals($owner) as [$a, $b]) {
                if ($a <= $start && $b >= $end) {
                    $covered = true;
                    break;
                }
            }
            if (! $covered) {
                return false;
            }
        }

        return true;
    }
}
