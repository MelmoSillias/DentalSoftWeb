<?php

namespace App\Reporting\Application\Service;

use DateTimeInterface;
use InvalidArgumentException;

final class PatientDemographics
{
    private const DEFAULT_AGE_CUTS = [18, 31, 51, 65];
    private const DIMENSIONS = ['age', 'sex', 'registration', 'insurance', 'referral'];
    private const REFERRALS = [
        'reseaux sociaux' => 'Réseaux sociaux',
        'bouche a oreille' => 'Bouche à oreille',
        'recommandation' => 'Recommandation',
        'par un medecin' => 'Par un médecin',
        'publicite' => 'Publicité',
        'autres' => 'Autres',
    ];

    public static function validateAxes(string $rows, ?string $columns): void
    {
        if (!in_array($rows, self::DIMENSIONS, true) || ($columns !== null && ($rows === $columns || !in_array($columns, self::DIMENSIONS, true)))) {
            throw new InvalidArgumentException('Choisissez deux axes différents parmi les variables proposées, ou un seul axe.');
        }
    }

    /** @return list<int> */
    public static function parseAgeCuts(?string $input): array
    {
        if ($input === null) return self::DEFAULT_AGE_CUTS;

        $parts = explode(',', $input, 11);
        $cuts = [];
        $previous = 0;
        foreach ($parts as $part) {
            $part = trim($part);
            $cut = (int) $part;
            if (count($parts) > 10 || !preg_match('/^[0-9]{1,3}$/D', $part) || $cut <= $previous || $cut > 120) {
                throw new InvalidArgumentException('Saisissez de 1 à 10 âges entiers entre 1 et 120, séparés par des virgules et dans l’ordre croissant.');
            }
            $cuts[] = $previous = $cut;
        }

        return $cuts;
    }

    /** @param list<int> $ageCuts */
    public static function summarize(iterable $patients, DateTimeInterface $from, DateTimeInterface $to, string $rows, ?string $columns, array $ageCuts): array
    {
        $ageLabels = [];
        $min = 0;
        foreach ($ageCuts as $cut) {
            $ageLabels[] = $min === $cut - 1 ? "$min ans" : "{$min}–" . ($cut - 1) . ' ans';
            $min = $cut;
        }
        $ageLabels[] = "$min ans et plus";
        $ageLabels[] = 'Non renseigné';

        $labels = [
            'age' => $ageLabels,
            'sex' => ['Femme', 'Homme', 'Non renseigné'],
            'registration' => ['Inscrit sur la période', 'Inscrit avant la période', 'Non renseigné'],
            'insurance' => ['Avec profil assurance', 'Sans profil assurance'],
            'referral' => [...array_values(self::REFERRALS), 'Non renseigné'],
        ];

        $counts = $columnTotals = [];
        $total = 0;
        foreach ($patients as $patient) {
            $row = self::category($rows, $patient, $from, $to, $ageCuts);
            $column = $columns === null ? 0 : self::category($columns, $patient, $from, $to, $ageCuts);
            $counts[$row][$column] = ($counts[$row][$column] ?? 0) + 1;
            $columnTotals[$column] = ($columnTotals[$column] ?? 0) + 1;
            ++$total;
        }
        $columnLabels = $columns === null ? ['Patients'] : $labels[$columns];
        $columnKeys = array_keys(array_intersect_key($columnLabels, $columnTotals));
        $resultRows = [];
        foreach ($labels[$rows] as $key => $label) {
            if (!isset($counts[$key])) continue;
            $values = array_map(fn (int $column) => $counts[$key][$column] ?? 0, $columnKeys);
            $resultRows[] = ['label' => $label, 'counts' => $values, 'total' => array_sum($values)];
        }

        return [
            'total' => $total,
            'rows' => $resultRows,
            'columns' => array_map(fn (int $key) => ['label' => $columnLabels[$key], 'total' => $columnTotals[$key]], $columnKeys),
        ];
    }

    private static function category(string $dimension, array $patient, DateTimeInterface $from, DateTimeInterface $to, array $ageCuts): int
    {
        return match ($dimension) {
            'age' => self::ageCategory($patient['birth'], $to, $ageCuts),
            'sex' => match (strtolower(trim((string) $patient['sex']))) {
                'f', 'femme' => 0,
                'm', 'homme' => 1,
                default => 2,
            },
            'registration' => match (true) {
                $patient['registered'] === null || $patient['registered'] > $to => 2,
                $patient['registered'] < $from => 1,
                default => 0,
            },
            'insurance' => $patient['insuranceId'] === null ? 1 : 0,
            'referral' => self::referralCategory((string) $patient['referral']),
        };
    }

    private static function ageCategory(?DateTimeInterface $birth, DateTimeInterface $to, array $cuts): int
    {
        if ($birth === null || $birth > $to) return count($cuts) + 1;
        $age = $birth->diff($to)->y;
        foreach ($cuts as $key => $cut) {
            if ($age < $cut) return $key;
        }

        return count($cuts);
    }

    private static function referralCategory(string $value): int
    {
        $value = strtr(mb_strtolower(trim($value)), ['é' => 'e', 'à' => 'a']);
        if ($value === '') return count(self::REFERRALS);
        $key = array_search($value, array_keys(self::REFERRALS), true);

        return $key === false ? count(self::REFERRALS) - 1 : $key;
    }
}
