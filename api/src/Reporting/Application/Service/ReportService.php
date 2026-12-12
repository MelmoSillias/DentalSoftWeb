<?php

namespace App\Reporting\Application\Service;

use App\Billing\Domain\Entity\ModeDePaiement;
use App\Billing\Domain\Entity\Facture;
use App\Billing\Domain\Entity\FactureAssurance;
use App\Billing\Domain\Entity\Paiement;
use App\Billing\Domain\Entity\Transaction;
use App\Billing\Infrastructure\Persistence\Doctrine\TransactionRepository;
use App\Billing\Application\Service\CabinetServiceBillingService;
use App\CareDelivery\Domain\Entity\ActeMedical;
use App\CareDelivery\Domain\Entity\Consultation;
use App\CareDelivery\Infrastructure\Persistence\Doctrine\ActeMedicalRepository;
use App\CareDelivery\Infrastructure\Persistence\Doctrine\ConsultationRepository;
use App\IdentityAccess\Domain\Entity\Employe;
use App\Inventory\Domain\Entity\Consommable;
use App\Inventory\Infrastructure\Persistence\Doctrine\ConsommableRepository;
use App\Patient\Infrastructure\Persistence\Doctrine\PatientRepository;
use App\Scheduling\Domain\Entity\Rdv;
use App\Scheduling\Infrastructure\Persistence\Doctrine\RdvRepository;
use App\Scheduling\Infrastructure\Persistence\Doctrine\SalleRepository;
use App\IdentityAccess\Infrastructure\Persistence\Doctrine\EmployeRepository;
use App\IdentityAccess\Infrastructure\Persistence\Doctrine\UserRepository;
use App\Settings\Application\Service\GlobalSettingsService;
use DateTime;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use DateTimeImmutable;
use DateTimeInterface;

class ReportService
{
    public function __construct(
        private PatientRepository $patientRepo,
        private TransactionRepository $transactionRepo,
        private RdvRepository $rdvRepo,
        private EmployeRepository $employeRepo,
        private SalleRepository $salleRepo,
        private ConsommableRepository $consommableRepo,
        private UserRepository $userRepo,
        private EntityManagerInterface $em,
        private ActeMedicalRepository $acteRepo,
        private ConsultationRepository $consultRepo,
        private CacheInterface $cache,
        private GlobalSettingsService $globalSettingsService,
        private CabinetServiceBillingService $cabinetServiceBilling,
    ) {}

    // ====================== HELPERS ======================

    private function remember(string $key, int $ttl, callable $builder): mixed
    {
        return $this->cache->get($key, function (ItemInterface $item) use ($ttl, $builder) {
            $item->expiresAfter($ttl);
            return $builder();
        });
    }

    private function resolveReportRange(?string $period, ?string $customStart, ?string $customEnd): array
    {
        $now = new DateTimeImmutable();

        if ($period === 'custom' && $customStart && $customEnd) {
            return [
                (new DateTimeImmutable($customStart))->setTime(0, 0, 0),
                (new DateTimeImmutable($customEnd))->setTime(23, 59, 59),
            ];
        }

        return match ($period) {
            'today' => [$now->setTime(0, 0, 0), $now->setTime(23, 59, 59)],
            'week'  => [$now->modify('-6 days')->setTime(0, 0, 0), $now->setTime(23, 59, 59)],
            'year'  => [$now->modify('-11 months')->setTime(0, 0, 0), $now->setTime(23, 59, 59)],
            default => [$now->modify('-29 days')->setTime(0, 0, 0), $now->setTime(23, 59, 59)], // month
        };
    }

    private function normalize(string $value): string
    {
        return str_replace(['é', 'è', 'ê', 'ë'], 'e', strtolower(trim($value)));
    }

    private function isRevenueTransactionType(?string $type): bool
    {
        return in_array($this->normalize((string) $type), ['entree', 'revenu', 'revenue'], true);
    }

    private function isExpenseTransactionType(?string $type): bool
    {
        return in_array($this->normalize((string) $type), ['sortie', 'depense', 'expense', 'exit'], true);
    }

    private function isCashMode(?string $mode): bool
    {
        return in_array($this->normalize((string) $mode), ['especes', 'espece', 'cash'], true);
    }

    public function computeCashRevenueForPeriod(DateTimeInterface $from, DateTimeInterface $to): float
    {
        $transactions = $this->transactionRepo->createQueryBuilder('t')
            ->leftJoin('t.modeDePaiement', 'm')
            ->andWhere('t.dateTransaction BETWEEN :from AND :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();

        $total = 0.0;
        foreach ($transactions as $tx) {
            if (!$tx->isValidated()) continue;
            if (!$this->isRevenueTransactionType($tx->getType())) {
                continue;
            }

            $modeType = (string) ($tx->getModeDePaiement()?->getType() ?? '');
            if ($this->isCashMode($modeType)) {
                $total += (float) ($tx->getMontant() ?? 0);
            }
        }

        return $total;
    }

    public function getReceptionStats(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $cacheKey = 'report.reception.stats.v2.' . $from->format('Ymd') . '.' . $to->format('Ymd');

        return $this->remember($cacheKey, 120, function () use ($from, $to) {
            $fromMutable = \DateTime::createFromImmutable($from);
            $toMutable = \DateTime::createFromImmutable($to);

            $globalStats = $this->globalStats($from->format('Y-m-d'), $to->format('Y-m-d'));
            $consultStats = $this->periodicConsultations($fromMutable, $toMutable);
            $appointmentStats = $this->periodicAppointments($fromMutable, $toMutable);
            $patientStats = $this->periodicPatients($fromMutable, $toMutable);

            $pendingConsultations = (int) $this->consultRepo->createQueryBuilder('c')
                ->select('COUNT(c.id)')
                ->innerJoin('c.patient', 'cp')
                ->andWhere('c.statut = 0')
                ->andWhere('c.CreatedAt BETWEEN :from AND :to')
                ->andWhere('cp.deletedAt IS NULL')
                ->setParameter('from', $from)
                ->setParameter('to', $to)
                ->getQuery()
                ->getSingleScalarResult();

            $pendingAppointments = (int) $this->rdvRepo->createQueryBuilder('r')
                ->select('COUNT(r.id)')
                ->innerJoin('r.patient', 'rp')
                ->andWhere('r.statut = 0')
                ->andWhere('r.dateRdv BETWEEN :from AND :to')
                ->andWhere('rp.deletedAt IS NULL')
                ->setParameter('from', $from)
                ->setParameter('to', $to)
                ->getQuery()
                ->getSingleScalarResult();

            return [
                'newPatients' => $patientStats['newPatients'] ?? 0,
                'totalConsultations' => $consultStats['total'] ?? 0,
                'pendingConsultations' => $pendingConsultations,
                'totalAppointments' => $appointmentStats['scheduled'] ?? 0,
                'pendingAppointments' => $pendingAppointments,
                'confirmedAppointments' => $appointmentStats['confirmed'] ?? 0,
                'cancelledAppointments' => $appointmentStats['cancelled'] ?? 0,
                'paidConsultations' => $consultStats['paid'] ?? 0,
                'freeConsultations' => $consultStats['free'] ?? 0,
                'absentAppointments' => $appointmentStats['cancelled'] ?? 0,
                'paidInvoices' => $consultStats['paid'] ?? 0,
                'cashRevenue' => round((float) ($globalStats['inCash'] ?? 0), 2),
                'totalRevenue' => round((float) ($globalStats['revenueTotal'] ?? 0), 2),
            ];
        });
    }

    private function signedAmount(Transaction $tx): float
    {
        $amount = (float) ($tx->getMontant() ?? 0);
        return $this->isRevenueTransactionType($tx->getType()) ? $amount : -$amount;
    }

    /**
     * Charge les consultations d'une période avec toutes les relations nécessaires au calcul.
     * Non mis en cache : les entités évoluent (clôture, actes, paiements) et une sérialisation
     * Doctrine figerait statut/collections, excluant les actes du total.
     *
     * @return Consultation[]
     */
    private function loadConsultationsForPeriod(DateTimeInterface $from, DateTimeInterface $to): array
    {
        return $this->consultRepo->createQueryBuilder('c')
            ->select('c', 'p', 'm', 'f', 'fp', 'fa', 'a', 'pay')
            ->distinct()
            ->leftJoin('c.patient', 'p')
            ->leftJoin('c.medecin', 'm')
            ->leftJoin('c.facture', 'f')
            ->leftJoin('f.paiements', 'fp')
            ->leftJoin('c.factureAssurance', 'fa')
            ->leftJoin('c.actes', 'a')
            ->leftJoin('c.paiement', 'pay')
            ->andWhere('c.CreatedAt BETWEEN :from AND :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();
    }

    // ====================== RAPPORTS GÉNÉRAUX ======================

    /**
     * Totaux trésorerie / effectifs pour la période.
     *
     * @deprecated Ne plus exposer capitalTotal / revenueTotal comme KPI « Capital » / « Total facturé »
     *             dans la vue d'ensemble admin. Utiliser revenueTotal, expenseTotal, resultTotal
     *             pour la trésorerie ; facturé/encaissé viennent de periodicDoctorReports.
     *             capitalTotal / capitalBreakdown / inCash restent pour payment-balances et réception.
     */
    public function globalStats(?string $from, ?string $to): array
    {
        $cacheKey = sprintf('report.globalStats.v2.%s.%s', $from ?? 'none', $to ?? 'none');

        return $this->remember($cacheKey, 120, function () use ($from, $to) {
            $fromDate = $from ? DateTimeImmutable::createFromFormat('Y-m-d', $from)?->setTime(0, 0) : null;
            $toDate   = $to   ? DateTimeImmutable::createFromFormat('Y-m-d', $to)?->setTime(23, 59, 59) : null;
            $servicesCabinet = $this->cabinetServiceBilling->summarizePeriod(
                $fromDate ?? new DateTimeImmutable('1900-01-01'),
                $toDate ?? new DateTimeImmutable()
            );

            $transactions = $this->transactionRepo->createQueryBuilder('t')
                ->leftJoin('t.modeDePaiement', 'm')
                ->where('t.dateTransaction BETWEEN :from AND :to')
                ->setParameter('from', $fromDate ?? new DateTimeImmutable('1900-01-01'))
                ->setParameter('to', $toDate ?? new DateTimeImmutable())
                ->getQuery()->getResult();

            $capitalTotal = $inCash = $revenueTotal = $expenseTotal = 0.0;
            $capitalBreakdown = [];
            $insuranceRefunds = 0.0;

            foreach ($transactions as $tx) {
                if (!$tx->isValidated()) continue;
                $signed = $this->signedAmount($tx);
                $mode   = (string) ($tx->getModeDePaiement()?->getType() ?? 'Inconnu');

                $capitalTotal += $signed;
                $capitalBreakdown[$mode] = ($capitalBreakdown[$mode] ?? 0) + $signed;

                if ($this->isCashMode($mode) && $this->isRevenueTransactionType($tx->getType())) {
                    $inCash += (float) $tx->getMontant();
                }
                if ($this->isRevenueTransactionType($tx->getType())) {
                    $revenueTotal += (float) $tx->getMontant();
                    if ($tx->getRolePaiement() === 'insurance_lot') $insuranceRefunds += (float) $tx->getMontant();
                } elseif ($this->isExpenseTransactionType($tx->getType())) {
                    $expenseTotal += (float) $tx->getMontant();
                }
            }

            $fixedEmployees = $this->employeRepo->findBy(['typeSalaire' => 'fixe', 'deletedAt' => null]);

            return [
                'patientsTotal'     => $this->patientRepo->count(['deletedAt' => null]),
                // capitalTotal conservé pour payment-balances / réception (plus un KPI overview)
                'capitalTotal'      => $capitalTotal,
                'capitalBreakdown'  => $capitalBreakdown,
                'inCash'            => $inCash,
                'revenueTotal'      => $revenueTotal,
                'expenseTotal'      => $expenseTotal,
                'resultTotal'       => $revenueTotal - $expenseTotal,
                'insuranceRefundsCollected' => round($insuranceRefunds, 2),
                'insuranceOutstandingCurrent' => $this->insuranceOutstandingCurrent(),
                'servicesCabinet'   => $servicesCabinet,
                'employeesTotal'    => $this->employeRepo->count(['deletedAt' => null]),
                'payrollFixed'      => array_sum(array_map(
                    static fn($e) => (float) ($e->getValeurSalaire() ?? 0),
                    $fixedEmployees
                )),
                'payrollFixedCount' => count($fixedEmployees),
                'consultRoomsCount' => $this->salleRepo->count([]),
                'consumablesCount'  => $this->consommableRepo->count([]),
                'usersByRole'       => [
                    'administrateur' => $this->userRepo->countByRole('ROLE_ADMIN'),
                    'receptionniste' => $this->userRepo->countByRole('ROLE_RECEPTIONNISTE'),
                    'medecins'       => $this->userRepo->countByRole('ROLE_MEDECIN'),
                ],
            ];
        });
    }

    /** Current insurer receivables, across all periods; partial refunds stay at lot level. */
    private function insuranceOutstandingCurrent(): float
    {
        $claims = $this->em->createQueryBuilder()
            ->select('f', 'l', 't', 's', 'c', 'a')
            ->from(FactureAssurance::class, 'f')
            ->leftJoin('f.consultation', 'c')->leftJoin('c.actes', 'a')
            ->leftJoin('f.serviceCabinet', 's')
            ->leftJoin('f.lotFactureAssurance', 'l')->leftJoin('l.transactions', 't')
            ->andWhere('c.statut = 1 OR s.statut = :active')->setParameter('active', 'effectue')
            ->getQuery()->getResult();
        $unassigned = 0.0;
        $lots = [];
        foreach ($claims as $claim) {
            if ($claim->isRecouvre()) continue;
            $amount = (float) $claim->computeTotals()['montantAssureur'];
            $lot = $claim->getLotFactureAssurance();
            if ($lot === null) { $unassigned += $amount; continue; }
            $key = $lot->getId();
            if (!isset($lots[$key])) $lots[$key] = ['amount' => 0.0, 'lot' => $lot];
            $lots[$key]['amount'] += $amount;
        }
        foreach ($lots as $entry) {
            $refunded = 0.0;
            foreach ($entry['lot']->getTransactions() as $tx) {
                if ($tx->isValidated() && $tx->getRolePaiement() === 'insurance_lot') $refunded += (float) $tx->getMontant();
            }
            $unassigned += max(0.0, $entry['amount'] - $refunded);
        }
        return round($unassigned, 2);
    }

    public function employeesDistribution(): array
    {
        return $this->remember('report.employeesDistribution', 360, function () {
            $rows = $this->em->createQueryBuilder()
                ->select('e.type, COUNT(e.id) AS cnt')
                ->from(Employe::class, 'e')
                ->andWhere('e.deletedAt IS NULL')
                ->groupBy('e.type')
                ->getQuery()->getArrayResult();

            $distribution = [];
            foreach ($rows as $row) {
                $distribution[$row['type'] . 's'] = (int) $row['cnt'];
            }
            return $distribution;
        });
    }

    public function buildPatientsReport(): array
    {
        return $this->remember('report.patientsReport', 300, function () {
            $patients = $this->patientRepo->findBy(['deletedAt' => null]);
            $male = $female = $sexUnknown = $totalAge = $withBirth = $ageUnknown = 0;
            $ageGroups = ['<18' => 0, '18-30' => 0, '31-50' => 0, '51+' => 0, 'unknown' => 0];
            $regions = [];
            $today = new DateTimeImmutable();

            foreach ($patients as $patient) {
                $sex = trim((string) $patient->getSexe());
                if ($sex === 'Homme') {
                    $male++;
                } elseif ($sex === 'Femme') {
                    $female++;
                } else {
                    $sexUnknown++;
                }

                $birth = $patient->getDateNaissance();
                if ($birth) {
                    $age = $today->diff($birth)->y;
                    $totalAge += $age;
                    $withBirth++;
                    if ($age < 18) {
                        $ageGroups['<18']++;
                    } elseif ($age <= 30) {
                        $ageGroups['18-30']++;
                    } elseif ($age <= 50) {
                        $ageGroups['31-50']++;
                    } else {
                        $ageGroups['51+']++;
                    }
                } else {
                    $ageUnknown++;
                    $ageGroups['unknown']++;
                }

                $address = trim((string) $patient->getAdresse());
                if ($address) {
                    $chunks = preg_split('/\s*,\s*/', $address);
                    $region = trim(end($chunks));
                    if ($region) {
                        $regions[$region] = ($regions[$region] ?? 0) + 1;
                    }
                }
            }

            arsort($regions);

            return [
                'male'       => $male,
                'female'     => $female,
                'sexUnknown' => $sexUnknown,
                'ageGroups'  => $ageGroups,
                'ageUnknown' => $ageUnknown,
                'averageAge' => $withBirth > 0 ? (int) round($totalAge / $withBirth) : 0,
                'regions'    => array_map(
                    fn($region, $count) => ['region' => $region, 'count' => $count],
                    array_keys($regions),
                    array_values($regions)
                ),
            ];
        });
    }

    public function globalPatients(): array
    {
        return $this->remember('report.globalPatients', 300, function () {
            $base   = $this->buildPatientsReport();
            $groups = $base['ageGroups'];

            return [
                'total'      => $this->patientRepo->count(['deletedAt' => null]),
                'male'       => $base['male'],
                'female'     => $base['female'],
                'sexUnknown' => $base['sexUnknown'] ?? 0,
                'minors'     => $groups['<18'] ?? 0,
                'adults'     => ($groups['18-30'] ?? 0) + ($groups['31-50'] ?? 0),
                'seniors'    => $groups['51+'] ?? 0,
                'ageUnknown' => $base['ageUnknown'] ?? ($groups['unknown'] ?? 0),
                'averageAge' => $base['averageAge'] ?? 0,
            ];
        });
    }

    public function globalPatientReferrals(): array
    {
        return $this->remember('report.globalPatientReferrals', 300, function () {
            $rows = $this->patientRepo->createQueryBuilder('p')
                ->select('p.referencement AS source, COUNT(p.id) AS cnt')
                ->andWhere('p.deletedAt IS NULL')
                ->groupBy('p.referencement')
                ->orderBy('cnt', 'DESC')
                ->getQuery()
                ->getArrayResult();

            return array_map(fn($r) => [
                'source' => $r['source'] ?? 'Non renseigné',
                'count'  => (int) $r['cnt'],
            ], $rows);
        });
    }

    /** @param list<int> $ageCuts */
    public function patientDemographics(DateTimeImmutable $from, DateTimeImmutable $to, string $rows, ?string $columns, array $ageCuts): array
    {
        $visits = $this->consultRepo->createQueryBuilder('c')
            ->select('1')
            ->andWhere('c.patient = p.id')
            ->andWhere('c.CreatedAt BETWEEN :from AND :to');
        $patients = $this->patientRepo->createQueryBuilder('p')
            ->select('p.dateNaissance AS birth', 'p.sexe AS sex', 'p.dateInscription AS registered', 'p.referencement AS referral', 'ap.id AS insuranceId')
            ->leftJoin('p.assuranceProfile', 'ap')
            ->andWhere('p.deletedAt IS NULL')
            ->andWhere('EXISTS (' . $visits->getDQL() . ')')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->toIterable();

        return PatientDemographics::summarize($patients, $from, $to, $rows, $columns, $ageCuts);
    }

    public function periodicPatients(?\DateTime $from, ?\DateTime $to): array
    {
        $from = $from ? (clone $from)->setTime(0, 0, 0) : null;
        $to = $to ? (clone $to)->setTime(23, 59, 59) : null;
        $cacheKey = 'report.periodicPatients.v3.' . ($from?->format('Ymd') ?? '') . '.' . ($to?->format('Ymd') ?? '');

        return $this->remember($cacheKey, 180, function () use ($from, $to) {
            $qb = $this->patientRepo->createQueryBuilder('p')
                ->select('COUNT(p.id) AS cnt')
                ->andWhere('p.deletedAt IS NULL');

            if ($from) {
                $qb->andWhere('p.dateInscription >= :from')->setParameter('from', $from);
            }
            if ($to) {
                $qb->andWhere('p.dateInscription <= :to')->setParameter('to', $to);
            }

            $newPatients = (int) $qb->getQuery()->getSingleScalarResult();

            $returningQb = $this->consultRepo->createQueryBuilder('c')
                ->select('COUNT(DISTINCT p2.id)')
                ->join('c.patient', 'p2')
                ->andWhere('p2.deletedAt IS NULL');

            if ($from) {
                $returningQb
                    ->andWhere('c.CreatedAt >= :from')
                    ->andWhere('p2.dateInscription < :from')
                    ->setParameter('from', $from);
            } else {
                // An unbounded period has no registrations preceding its start.
                $returningQb->andWhere('1 = 0');
            }
            if ($to) {
                $returningQb->andWhere('c.CreatedAt <= :to')->setParameter('to', $to);
            }

            $returningPatients = (int) $returningQb->getQuery()->getSingleScalarResult();

            $seenQb = $this->consultRepo->createQueryBuilder('c')
                ->select('COUNT(DISTINCT p.id) AS patients, COUNT(c.id) AS visits')
                ->join('c.patient', 'p')->andWhere('p.deletedAt IS NULL');
            if ($from) $seenQb->andWhere('c.CreatedAt >= :from')->setParameter('from', $from);
            if ($to) $seenQb->andWhere('c.CreatedAt <= :to')->setParameter('to', $to);
            $seen = $seenQb->getQuery()->getSingleResult();
            $newSeenQb = clone $seenQb;
            $newSeenQb->select('COUNT(DISTINCT p.id)');
            if ($from) $newSeenQb->andWhere('p.dateInscription >= :from');
            if ($to) $newSeenQb->andWhere('p.dateInscription <= :to');
            $newPatientsSeen = (int) $newSeenQb->getQuery()->getSingleScalarResult();

            return [
                'newPatients'       => $newPatients,
                'returningPatients' => $returningPatients,
                'uniquePatientsSeen' => (int) $seen['patients'],
                'newPatientsSeen' => $newPatientsSeen,
                'repeatConsultations' => max(0, (int) $seen['visits'] - (int) $seen['patients']),
            ];
        });
    }

    public function buildRevenueTrend(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $transactions = $this->transactionRepo->createQueryBuilder('t')
            ->andWhere('t.dateTransaction BETWEEN :start AND :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getResult();

        $byDay = [];
        foreach ($transactions as $tx) {
            if (!$tx->isValidated()) continue;
            $date = $tx->getDateTransaction()?->format('Y-m-d');
            if (!$date) {
                continue;
            }

            $byDay[$date] = ($byDay[$date] ?? 0) + $this->signedAmount($tx);
        }

        ksort($byDay);

        return array_map(static fn(string $date, float $amount) => [
            'date' => $date,
            'amount' => round($amount),
        ], array_keys($byDay), array_values($byDay));
    }

    public function buildAppointmentsTrend(DateTimeInterface $start, DateTimeInterface $end): array
    {
        $rows = $this->em->createQueryBuilder()
            ->select("DATE(COALESCE(r.dateRdv, c.CreatedAt)) AS date")
            ->addSelect("COUNT(DISTINCT r.id) AS appointments")
            ->addSelect("COUNT(DISTINCT c.id) AS consultations")
            ->from(Rdv::class, 'r')
            ->leftJoin(Consultation::class, 'c', 'WITH', 'DATE(r.dateRdv) = DATE(c.CreatedAt)')
            ->where('r.dateRdv BETWEEN :start AND :end OR c.CreatedAt BETWEEN :start AND :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->groupBy('date')
            ->orderBy('date')
            ->getQuery()
            ->getArrayResult();

        return array_map(fn($r) => [
            'date' => $r['date'],
            'appointments' => (int)$r['appointments'],
            'consultations' => (int)$r['consultations'],
        ], $rows);
    }

    /** Daily activity uses the same revenue attribution as the period report. */
    public function dailyPayrollActivities(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $consultations = $this->loadConsultationsForPeriod($from, $to);
        $reliquats = $this->loadReliquatPaymentsByDoctor($from, $to, true);
        $byDoctor = [];
        $doctors = [];
        foreach ($consultations as $consultation) {
            $doctor = $consultation->getMedecin();
            $date = $consultation->getCreatedAt()?->format('Y-m-d');
            if (!$doctor || !$date) continue;
            $doctors[$doctor->getId()] = $doctor;
            $byDoctor[$doctor->getId()][$date]['consultations'][] = $consultation;
        }
        foreach ($reliquats as $doctorId => $payments) {
            foreach ($payments as $payment) {
                $date = DateTimeImmutable::createFromFormat('!d/m/Y', $payment['date'] ?? '');
                if (!$date) continue;
                $byDoctor[$doctorId][$date->format('Y-m-d')]['payments'][] = $payment;
                $doctor = ($payment['consultation'] ?? null)?->getMedecin();
                if ($doctor) $doctors[$doctorId] = $doctor;
            }
        }
        $result = [];
        foreach ($byDoctor as $doctorId => $days) {
            $doctor = $doctors[$doctorId] ?? $this->employeRepo->find($doctorId);
            if (!$doctor) continue;
            ksort($days);
            foreach ($days as $date => $activity) {
                $start = new DateTimeImmutable($date);
                $stats = $this->computeDoctorStats($doctor, $activity['consultations'] ?? [], $start, $start->setTime(23, 59, 59), $activity['payments'] ?? []);
                $result[$doctorId][] = ['day' => $date, 'revenueTotal' => round($stats['revenue_total'], 2), 'consultations' => $stats['consultations']];
            }
        }

        return $result;
    }

    public function periodicDoctorReports(DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $consultations = $this->loadConsultationsForPeriod($from, $to);
        $reliquatPaymentsByDoctor = $this->loadReliquatPaymentsByDoctor($from, $to);

        $consultationsByDoctor = [];
        $consultationCount = 0;
        foreach ($consultations as $consultation) {
            $consultationCount++;
            $doctorId = $consultation->getMedecin()?->getId();
            if ($doctorId === null) {
                continue;
            }
            $consultationsByDoctor[$doctorId][] = $consultation;
        }

        $doctors = $this->doctorsForPeriodReport($consultationsByDoctor, $reliquatPaymentsByDoctor);

        $doctorStats = [];
        $totalApport = $totalPartAssurance = $totalPaidCash = $totalRemuneration = $totalSalaries = 0.0;

        foreach ($doctors as $doctor) {
            $doctorId = $doctor->getId();
            $consults = $consultationsByDoctor[$doctorId] ?? [];
            $reliquatPayments = $reliquatPaymentsByDoctor[$doctorId] ?? [];
            $stats = $this->computeDoctorStats($doctor, $consults, $from, $to, $reliquatPayments);

            $totalApport += $stats['apport'];
            $totalPartAssurance += $stats['apport_assurance'];
            $totalPaidCash += $stats['revenue_cash'];
            $totalRemuneration += $stats['revenue_total'];
            $totalSalaries += $stats['salary'];

            $doctorStats[] = $stats;
        }

        $servicesCabinet = $this->cabinetServiceBilling->summarizePeriod($from, $to);

        return [
            'kpi' => [
                'billingBreakdown' => $this->billingBreakdown($doctorStats),
                'totalApport' => $totalApport,
                'totalPartAssurance' => $totalPartAssurance,
                'totalPaidCash' => $totalPaidCash,
                'totalRemuneration' => $totalRemuneration,
                'totalPaid' => $totalPaidCash,
                'totalRevenue' => $totalRemuneration,
                'afterFees' => $totalRemuneration - $totalSalaries,
                'totalSalaries' => $totalSalaries,
                'totalPatientRemaining' => array_sum(array_column($doctorStats, 'reliquat')),
                'totalCollectedCurrentActivities' => array_sum(array_column($doctorStats, 'revenue')),
                'totalCollectedPriorActivities' => array_sum(array_column($doctorStats, 'revenue_reliquats')),
                'totalConsultations' => $consultationCount,
                'servicesCabinet' => $servicesCabinet,
                'totalCabinetApport' => $servicesCabinet['facture'],
                'totalCabinetRevenue' => $servicesCabinet['encaisse'],
                'revenusServicesCabinet' => $servicesCabinet['encaisse'],
            ],
            'doctors' => $doctorStats,
        ];
    }

    private function billingBreakdown(array $doctorStats): array
    {
        $result = ['normalCount' => 0, 'normalAmount' => 0.0, 'insuredCount' => 0, 'insuredAmount' => 0.0];
        foreach ($doctorStats as $doctor) {
            foreach ($doctor['actes'] as $act) {
                $prefix = $act['isInsurance'] ? 'insured' : 'normal';
                $result[$prefix . 'Count']++;
                $result[$prefix . 'Amount'] += $act['montant'];
            }
        }
        return $result;
    }

    /**
     * Médecins actifs, plus les médecins supprimés qui ont une activité sur la période.
     *
     * @param array<int, list<Consultation>> $consultationsByDoctor
     * @param array<int, list<mixed>> $reliquatPaymentsByDoctor
     * @return Employe[]
     */
    private function doctorsForPeriodReport(array $consultationsByDoctor, array $reliquatPaymentsByDoctor): array
    {
        $doctors = [];
        foreach ($this->employeRepo->FindAllMedecin() ?? [] as $doctor) {
            if (!$doctor instanceof Employe || $doctor->getId() === null) {
                continue;
            }
            $doctors[$doctor->getId()] = $doctor;
        }

        $activityIds = array_unique([
            ...array_map('intval', array_keys($consultationsByDoctor)),
            ...array_map('intval', array_keys($reliquatPaymentsByDoctor)),
        ]);

        foreach ($activityIds as $doctorId) {
            if ($doctorId <= 0 || isset($doctors[$doctorId])) {
                continue;
            }

            $doctor = $this->employeRepo->find($doctorId);
            if (!$doctor instanceof Employe || !$doctor->isDeleted()) {
                continue;
            }

            if (strtolower((string) $doctor->getType()) !== 'medecin') {
                continue;
            }

            $doctors[$doctorId] = $doctor;
        }

        return array_values($doctors);
    }

    /**
     * @return array{amount: float, labels: string[], medecinAmount: float, cabinetAmount: float, medecinLabels: string[], cabinetLabels: string[]}
     */
    private function computeConsultationActs(Consultation $consultation, bool $includeActs): array
    {
        if (!$includeActs) {
            return [
                'amount' => 0.0,
                'labels' => [],
                'medecinAmount' => 0.0,
                'cabinetAmount' => 0.0,
                'medecinLabels' => [],
                'cabinetLabels' => [],
            ];
        }

        $amount = 0.0;
        $labels = [];
        foreach ($consultation->getActes() as $acte) {
            if (!$acte instanceof ActeMedical) {
                continue;
            }
            $lineTotal = (float) (($acte->getPrix() ?? 0) * max(1, (int) ($acte->getQuantite() ?? 1)));
            $amount += $lineTotal;
            $label = trim((string) ($acte->getType() ?? ''));
            if ($label === '') {
                $label = trim((string) ($acte->getDescription() ?? ''));
            }
            if ($label !== '') {
                $labels[] = $label;
            }
        }

        return [
            'amount' => $amount,
            'labels' => $labels,
            'medecinAmount' => $amount,
            'cabinetAmount' => 0.0,
            'medecinLabels' => $labels,
            'cabinetLabels' => [],
        ];
    }

    /**
     * @return array{
     *     consultationAmount: float,
     *     actsAmount: float,
     *     actsAmountMedecin: float,
     *     actsAmountCabinet: float,
     *     totalAmount: float,
     *     apportMedecin: float,
     *     apportCabinet: float,
     *     apportPatient: float,
     *     apportPatientMedecin: float,
     *     apportAssurance: float,
     *     apportAssuranceMedecin: float,
     *     patientPaid: float,
     *     reliquat: float,
     *     isPaidConsultation: bool,
     *     isInsurance: bool,
     *     actLabels: string[],
     *     actLabelsMedecin: string[],
     *     actLabelsCabinet: string[],
     *     split: array<string, mixed>
     * }
     */
    private function resolveConsultationBilling(Consultation $consultation): array
    {
        $isClosed = $consultation->getStatut() === 1;
        $acts = $this->computeConsultationActs($consultation, $isClosed);
        $actsAmount = $acts['amount'];
        $actLabels = $acts['labels'];

        $factureAssurance = $consultation->getFactureAssurance();
        if ($factureAssurance !== null) {
            if (!$isClosed) {
                $consultationFee = $factureAssurance->isConsultationPayante()
                    ? (float) $factureAssurance->getConsultationAmount()
                    : 0.0;
                $totalAmount = $consultationFee;
                $rate = $factureAssurance->getCoverageRate();
                $rateValue = $rate === null ? null : max(0.0, min(100.0, (float) $rate));
                $apportAssurance = $rateValue === null
                    ? 0.0
                    : max(0.0, min($totalAmount, ($totalAmount * $rateValue) / 100));
                $apportPatient = max(0.0, $totalAmount - $apportAssurance);
            } else {
                $totals = $factureAssurance->computeTotals();
                $totalAmount = (float) ($totals['montantTotal'] ?? 0.0);
                $apportPatient = (float) ($totals['montantPatient'] ?? 0.0);
                $apportAssurance = (float) ($totals['montantAssureur'] ?? 0.0);
            }

            $patientPaid = $this->sumValidatedInsurancePatientPayments($consultation)
                + $this->sumValidatedTicketPayment($consultation);
            $consultationAmount = $factureAssurance->isConsultationPayante()
                ? (float) $factureAssurance->getConsultationAmount()
                : 0.0;

            $attribution = $this->buildAttributionApport(
                $totalAmount,
                $apportPatient,
                $apportAssurance,
                $consultationAmount,
                $acts,
                true,
            );

            return [
                'consultationAmount' => $consultationAmount,
                'actsAmount' => $isClosed ? $actsAmount : 0.0,
                'actsAmountMedecin' => $isClosed ? $acts['medecinAmount'] : 0.0,
                'actsAmountCabinet' => $isClosed ? $acts['cabinetAmount'] : 0.0,
                'totalAmount' => $totalAmount,
                'apportMedecin' => $attribution['apportMedecin'],
                'apportCabinet' => $attribution['apportCabinet'],
                'apportPatient' => $apportPatient,
                'apportPatientMedecin' => $attribution['apportPatientMedecin'],
                'apportAssurance' => $apportAssurance,
                'apportAssuranceMedecin' => $attribution['apportAssuranceMedecin'],
                'patientPaid' => $patientPaid,
                'reliquat' => max(0.0, $apportPatient - $patientPaid),
                'isPaidConsultation' => $apportPatient > 0.0,
                'isInsurance' => true,
                'actLabels' => $isClosed ? $actLabels : [],
                'actLabelsMedecin' => $isClosed ? $acts['medecinLabels'] : [],
                'actLabelsCabinet' => [],
            ];
        }

        $consultationAmount = $this->sumValidatedTicketPayment($consultation);
        $totalAmount = $consultationAmount + $actsAmount;
        $patientPaid = $consultationAmount + $this->sumValidatedFacturePayments($consultation);

        $attribution = $this->buildAttributionApport(
            $totalAmount,
            $totalAmount,
            0.0,
            $consultationAmount,
            $acts,
            false,
        );

        return [
            'consultationAmount' => $consultationAmount,
            'actsAmount' => $actsAmount,
            'actsAmountMedecin' => $acts['medecinAmount'],
            'actsAmountCabinet' => $acts['cabinetAmount'],
            'totalAmount' => $totalAmount,
            'apportMedecin' => $attribution['apportMedecin'],
            'apportCabinet' => $attribution['apportCabinet'],
            'apportPatient' => $totalAmount,
            'apportPatientMedecin' => $attribution['apportPatientMedecin'],
            'apportAssurance' => 0.0,
            'apportAssuranceMedecin' => 0.0,
            'patientPaid' => $patientPaid,
            'reliquat' => max(0.0, $totalAmount - $patientPaid),
            'isPaidConsultation' => $consultationAmount > 0.0,
            'isInsurance' => false,
            'actLabels' => $actLabels,
            'actLabelsMedecin' => $acts['medecinLabels'],
            'actLabelsCabinet' => [],
        ];
    }

    /**
     * @param array<string, mixed> $acts
     * @return array{
     *     apportMedecin: float,
     *     apportCabinet: float,
     *     apportPatientMedecin: float,
     *     apportAssuranceMedecin: float
     * }
     */
    private function buildAttributionApport(
        float $totalAmount,
        float $apportPatient,
        float $apportAssurance,
        float $consultationAmount,
        array $acts,
        bool $isInsurance,
    ): array {
        if ($isInsurance) {
            return [
                'apportMedecin' => round($totalAmount, 2),
                'apportCabinet' => 0.0,
                'apportPatientMedecin' => round($apportPatient, 2),
                'apportAssuranceMedecin' => round($apportAssurance, 2),
            ];
        }

        $full = round($consultationAmount + (float) ($acts['amount'] ?? 0.0), 2);

        return [
            'apportMedecin' => $full,
            'apportCabinet' => 0.0,
            'apportPatientMedecin' => $full,
            'apportAssuranceMedecin' => 0.0,
        ];
    }

    private function buildConsultationActLineDescription(bool $hasConsultationFee, array $actLabels): string
    {
        $parts = $hasConsultationFee ? ['Consultation'] : [];
        foreach ($actLabels as $label) {
            $parts[] = $label;
        }

        return implode(' + ', $parts) ?: 'Consultation';
    }

    private function computeDoctorSalary(Employe $doctor, float $revenue): float
    {
        return match ($doctor->getTypeSalaire()) {
            'pourcentage', 'percentage' => ($doctor->getValeurSalaire() ?? 0) / 100 * $revenue,
            'non_defini' => 0.0,
            default => (float) ($doctor->getValeurSalaire() ?? 0),
        };
    }

    /**
     * @param array<int, array<string, mixed>> $reliquatPayments
     */
    private function computeDoctorStats(
        Employe $doctor,
        array $consultations,
        DateTimeImmutable $from,
        DateTimeImmutable $to,
        array $reliquatPayments,
    ): array {
        $paidConsultations = 0;
        $apport = $revenue = $reliquat = $revenueAssurance = 0.0;
        $apportPatient = $apportAssurance = 0.0;
        $apportConsultations = $apportActes = 0.0;
        $revenueConsultations = $revenueActes = 0.0;
        $newPatients = $returningPatients = 0;
        $seenPatientIds = [];
        $repeatConsultations = $unknownRegistrationPatients = 0;
        $actesList = [];

        foreach ($consultations as $consultation) {
            $billing = $this->resolveConsultationBilling($consultation);

            if ($billing['isPaidConsultation']) {
                $paidConsultations++;
            }

            $apport += $billing['apportMedecin'];
            $apportPatient += $billing['apportPatientMedecin'];
            $apportAssurance += $billing['apportAssuranceMedecin'];
            $apportConsultations += $billing['consultationAmount'];
            $apportActes += $billing['actsAmountMedecin'];
            $revenueAssurance += $billing['apportAssuranceMedecin'];

            $paymentBreakdown = $this->sumConsultationPaymentsInPeriodBreakdown($consultation, $from, $to);
            $paymentAllocation = $this->allocatePeriodPaymentsForMedecin($consultation, $paymentBreakdown, $billing);
            $revenue += $paymentAllocation['medecin'];
            if ($billing['isInsurance']) {
                $revenueConsultations += $paymentAllocation['medecin'];
            } else {
                $revenueConsultations += $paymentBreakdown['ticket'];
                $revenueActes += $paymentAllocation['medecin'] - $paymentBreakdown['ticket'];
            }
            $reliquat += max(0.0, $billing['apportPatientMedecin'] - $paymentAllocation['medecin']);

            $patientId = $consultation->getPatient()?->getId();
            if ($patientId !== null) {
                if (!isset($seenPatientIds[$patientId])) {
                    $seenPatientIds[$patientId] = true;
                    $registeredAt = $consultation->getPatient()?->getDateInscription();
                    if ($registeredAt !== null && $registeredAt >= $from && $registeredAt <= $to) $newPatients++;
                    elseif ($registeredAt !== null && $registeredAt < $from) $returningPatients++;
                    else $unknownRegistrationPatients++;
                } else {
                    $repeatConsultations++;
                }
            }

            $hasConsultationFee = $billing['consultationAmount'] > 0.0;

            $actesList[] = [
                'date' => $consultation->getCreatedAt()?->format('d/m/Y'),
                'patient' => $consultation->getPatient()?->getFullName() ?? 'Inconnu',
                'description' => $this->buildConsultationActLineDescription(
                    $hasConsultationFee,
                    $billing['actLabelsMedecin']
                ),
                'montant' => $billing['apportMedecin'],
                'montantPaye' => $billing['patientPaid'],
                'montantPatient' => $billing['apportPatientMedecin'],
                'montantAssurance' => $billing['apportAssuranceMedecin'],
                'isInsurance' => $billing['isInsurance'],
            ];
        }

        $revenueReliquatsMedecin = 0.0;
        foreach ($reliquatPayments as $payment) {
            $consultation = $payment['consultation'] ?? null;
            $amount = (float) ($payment['montant'] ?? 0.0);
            if (!$consultation instanceof Consultation || $amount <= 0.0) {
                $revenueReliquatsMedecin += $amount;
                continue;
            }

            $billing = $this->resolveConsultationBilling($consultation);
            $allocation = $this->allocateReliquatPaymentForMedecin($amount, $billing);
            $revenueReliquatsMedecin += $allocation['medecin'];
        }

        $revenueCash = $revenue + $revenueReliquatsMedecin;
        $revenueTotal = $revenueCash + $revenueAssurance;

        return [
            'id' => $doctor->getId(),
            'name' => $doctor->getFullName(),
            'typeSalaire' => $doctor->getTypeSalaire(),
            'consultations' => count($consultations),
            'new_patients' => $newPatients,
            'returning_patients' => $returningPatients,
            'unique_patients' => count($seenPatientIds),
            'repeat_consultations' => $repeatConsultations,
            'patients_without_registration_date' => $unknownRegistrationPatients,
            'revenue' => $revenue,
            'revenue_consultations' => $revenueConsultations,
            'revenue_actes' => $revenueActes,
            'revenue_reliquats' => $revenueReliquatsMedecin,
            'revenue_assurance' => $revenueAssurance,
            'revenue_cash' => $revenueCash,
            'revenue_total' => $revenueTotal,
            'apport' => $apport,
            'apport_patient' => $apportPatient,
            'apport_assurance' => $apportAssurance,
            'apport_consultations' => $apportConsultations,
            'apport_actes' => $apportActes,
            'reliquat' => $reliquat,
            'consultations_paid' => $paidConsultations,
            'salary' => $this->computeDoctorSalary($doctor, $revenueTotal),
            'actes' => $actesList,
            // Strip Doctrine entities — $this->json() would hit CircularReference on Consultation.
            'paiements_reliquats' => array_map(
                static function (array $payment): array {
                    unset($payment['consultation']);

                    return $payment;
                },
                $reliquatPayments
            ),
            'paiements_reliquats_total' => $revenueReliquatsMedecin,
        ];
    }

    /**
     * @param array{ticket: float, facture: float, total: float} $paymentBreakdown
     * @param array<string, mixed> $billing
     * @return array{medecin: float, cabinet: float}
     */
    private function allocatePeriodPaymentsForMedecin(
        Consultation $consultation,
        array $paymentBreakdown,
        array $billing,
    ): array {
        unset($consultation, $billing);

        return [
            'medecin' => (float) ($paymentBreakdown['total'] ?? 0.0),
            'cabinet' => 0.0,
        ];
    }

    /**
     * @param array<string, mixed> $billing
     * @return array{medecin: float, cabinet: float}
     */
    private function allocateReliquatPaymentForMedecin(float $amount, array $billing): array
    {
        unset($billing);

        return ['medecin' => $amount, 'cabinet' => 0.0];
    }

    private function sumValidatedTicketPayment(Consultation $consultation): float
    {
        $ticket = $consultation->getPaiement();
        if ($ticket === null || !$this->isValidatedPayment($ticket)) {
            return 0.0;
        }

        if ($consultation->getFactureAssurance() !== null) {
            $role = $ticket->getTransaction()?->getRolePaiement();
            if ($role === 'patient_insurance') {
                return 0.0;
            }
        }

        return (float) $ticket->getMontant();
    }

    private function sumValidatedFacturePayments(Consultation $consultation): float
    {
        $facture = $consultation->getFacture();
        if ($facture === null) {
            return 0.0;
        }

        return (float) $facture->computePatientPaidAmount();
    }

    private function sumValidatedInsurancePatientPayments(Consultation $consultation): float
    {
        $factureAssurance = $consultation->getFactureAssurance();
        if ($factureAssurance === null) {
            return 0.0;
        }

        return $factureAssurance->computePatientPaidAmount();
    }

    private function sumInsurancePatientPaymentsInPeriod(
        Consultation $consultation,
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): float {
        $factureAssurance = $consultation->getFactureAssurance();
        if ($factureAssurance === null) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($factureAssurance->getPaiements() as $paiement) {
            $status = $paiement->getTransaction()?->getValidationStatus();
            if ($status !== null && $status !== 'validated') {
                continue;
            }
            $date = $paiement->getDate();
            if ($date === null || $date < $from || $date > $to) {
                continue;
            }
            $total += (float) $paiement->getMontant();
        }

        return max(0.0, $total);
    }

    private function isValidatedPayment(Paiement $payment): bool
    {
        $status = $payment->getTransaction()?->getValidationStatus();

        return $status === null || $status === 'validated';
    }

    private function isPaymentInPeriod(Paiement $payment, DateTimeInterface $from, DateTimeInterface $to): bool
    {
        $date = $payment->getDate();
        if ($date === null) {
            return false;
        }

        return $date >= $from && $date <= $to;
    }

    private function resolvePaymentConsultation(Paiement $payment): ?Consultation
    {
        $transaction = $payment->getTransaction();

        return $payment->getFacture()?->getConsultation()
            ?? $payment->getConsultation()
            ?? $payment->getFactureAssurance()?->getConsultation()
            ?? $transaction?->getConsultation()
            ?? $transaction?->getFacture()?->getConsultation();
    }

    private function isConsultationInPeriod(Consultation $consultation, DateTimeInterface $from, DateTimeInterface $to): bool
    {
        $createdAt = $consultation->getCreatedAt();
        if ($createdAt === null) {
            return false;
        }

        return $createdAt >= $from && $createdAt <= $to;
    }

    private function sumConsultationPaymentsInPeriod(
        Consultation $consultation,
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): float {
        return $this->sumConsultationPaymentsInPeriodBreakdown($consultation, $from, $to)['total'];
    }

    /**
     * @return array{ticket: float, facture: float, total: float}
     */
    private function sumConsultationPaymentsInPeriodBreakdown(
        Consultation $consultation,
        DateTimeInterface $from,
        DateTimeInterface $to,
    ): array {
        if ($consultation->getFactureAssurance() !== null) {
            $insurancePaid = $this->sumInsurancePatientPaymentsInPeriod($consultation, $from, $to);
            $ticketPaid = $this->sumValidatedTicketPayment($consultation);
            $ticketInPeriod = 0.0;
            $ticket = $consultation->getPaiement();
            if ($ticket !== null
                && $this->isValidatedPayment($ticket)
                && $this->isPaymentInPeriod($ticket, $from, $to)
                && $ticket->getTransaction()?->getRolePaiement() !== 'patient_insurance') {
                $ticketInPeriod = $ticketPaid;
            }

            $total = $insurancePaid + $ticketInPeriod;

            return [
                'ticket' => $ticketInPeriod,
                'facture' => 0.0,
                'total' => $total,
            ];
        }

        $ticketPaid = 0.0;
        $facturePaid = 0.0;

        $ticket = $consultation->getPaiement();
        if ($ticket !== null && $this->isValidatedPayment($ticket) && $this->isPaymentInPeriod($ticket, $from, $to)) {
            $ticketPaid = (float) $ticket->getMontant();
        }

        $facture = $consultation->getFacture();
        if ($facture !== null) {
            foreach ($facture->getPaiements() as $payment) {
                if (!$this->isValidatedPayment($payment) || !$this->isPaymentInPeriod($payment, $from, $to)) {
                    continue;
                }

                $facturePaid += (float) $payment->getMontant();
            }
        }

        return [
            'ticket' => $ticketPaid,
            'facture' => $facturePaid,
            'total' => $ticketPaid + $facturePaid,
        ];
    }

    /**
     * @return array<int, list<array<string, mixed>>>
     */
    private function loadReliquatPaymentsByDoctor(DateTimeImmutable $from, DateTimeImmutable $to, bool $daily = false): array
    {
        $grouped = [];
        $seenTransactionIds = [];
        $processedPaymentTransactionIds = [];

        /** @var Paiement[] $paiements */
        $paiements = $this->em->createQueryBuilder()
            ->select('p', 'f', 'cf', 'ct', 'mf', 'mt', 'pf', 'pt', 'faf', 'taf', 'tp', 'tf', 'tc', 'pfa', 'pfac', 'pfam', 'pfap')
            ->from(Paiement::class, 'p')
            ->leftJoin('p.transaction', 'tp')
            ->leftJoin('tp.facture', 'tf')
            ->leftJoin('tp.consultation', 'tc')
            ->leftJoin('p.facture', 'f')
            ->leftJoin('f.consultation', 'cf')
            ->leftJoin('cf.medecin', 'mf')
            ->leftJoin('cf.patient', 'pf')
            ->leftJoin('cf.factureAssurance', 'faf')
            ->leftJoin('p.consultation', 'ct')
            ->leftJoin('ct.medecin', 'mt')
            ->leftJoin('ct.patient', 'pt')
            ->leftJoin('ct.factureAssurance', 'taf')
            ->leftJoin('p.factureAssurance', 'pfa')
            ->leftJoin('pfa.consultation', 'pfac')
            ->leftJoin('pfac.medecin', 'pfam')
            ->leftJoin('pfac.patient', 'pfap')
            ->where('p.date BETWEEN :from AND :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();

        foreach ($paiements as $payment) {
            if (!$this->isValidatedPayment($payment)) {
                continue;
            }

            $transactionId = $payment->getTransaction()?->getId();
            if ($transactionId !== null && isset($processedPaymentTransactionIds[$transactionId])) {
                continue;
            }

            $consultation = $this->resolvePaymentConsultation($payment);
            if ($consultation === null) {
                continue;
            }

            if ($daily
                ? $consultation->getCreatedAt()?->format('Y-m-d') === $payment->getDate()?->format('Y-m-d')
                : $this->isConsultationInPeriod($consultation, $from, $to)) {
                continue;
            }

            $doctorId = $consultation->getMedecin()?->getId();
            if ($doctorId === null) {
                continue;
            }

            if ($transactionId !== null) {
                $processedPaymentTransactionIds[$transactionId] = true;
            }

            $billing = $this->resolveConsultationBilling($consultation);
            $isInsurancePayment = $payment->getTransaction()?->getRolePaiement() === 'patient_insurance';

            $grouped[$doctorId][] = [
                'date' => $payment->getDate()?->format('d/m/Y') ?? '--',
                'consultation_date' => $consultation->getCreatedAt()?->format('d/m/Y') ?? '--',
                'patient' => $consultation->getPatient()?->getFullName() ?? 'Inconnu',
                'description' => $this->buildConsultationActLineDescription(
                    $billing['consultationAmount'] > 0.0,
                    $billing['actLabelsMedecin']
                ),
                'montant' => (float) $payment->getMontant(),
                'isInsurance' => $isInsurancePayment || $billing['isInsurance'],
                'consultation' => $consultation,
            ];

            if ($transactionId !== null) {
                $seenTransactionIds[$transactionId] = true;
            }
        }

        /** @var Transaction[] $transactions */
        $transactions = $this->em->createQueryBuilder()
            ->select('t', 'c', 'm', 'p', 'fa')
            ->from(Transaction::class, 't')
            ->innerJoin('t.consultation', 'c')
            ->innerJoin('c.medecin', 'm')
            ->leftJoin('c.patient', 'p')
            ->leftJoin('c.factureAssurance', 'fa')
            ->where('t.rolePaiement = :role')
            ->andWhere('t.validationStatus = :status')
            ->andWhere('t.dateTransaction BETWEEN :from AND :to')
            ->setParameter('role', 'patient_insurance')
            ->setParameter('status', 'validated')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getResult();

        foreach ($transactions as $transaction) {
            $transactionId = $transaction->getId();
            if ($transactionId !== null && isset($seenTransactionIds[$transactionId])) {
                continue;
            }

            $consultation = $transaction->getConsultation();
            if ($consultation === null || ($daily
                ? $consultation->getCreatedAt()?->format('Y-m-d') === $transaction->getDateTransaction()?->format('Y-m-d')
                : $this->isConsultationInPeriod($consultation, $from, $to))) {
                continue;
            }

            $doctorId = $consultation->getMedecin()?->getId();
            if ($doctorId === null) {
                continue;
            }

            $billing = $this->resolveConsultationBilling($consultation);
            $date = $transaction->getDateTransaction();

            $grouped[$doctorId][] = [
                'date' => $date?->format('d/m/Y') ?? '--',
                'consultation_date' => $consultation->getCreatedAt()?->format('d/m/Y') ?? '--',
                'patient' => $consultation->getPatient()?->getFullName() ?? 'Inconnu',
                'description' => $this->buildConsultationActLineDescription(
                    $billing['consultationAmount'] > 0.0,
                    $billing['actLabelsMedecin']
                ),
                'montant' => (float) $transaction->getMontant(),
                'isInsurance' => true,
            ];

            if ($transactionId !== null) {
                $seenTransactionIds[$transactionId] = true;
            }
        }

        return $grouped;
    }

    // ====================== AUTRES MÉTHODES (exemples optimisés) ======================

    /**
     * @return array{categories: list<array{id: ?string, label: string, total: int, items: list<array{label: string, value: int}>}>}
     */
    public function periodicActsStats(?DateTime $from, ?DateTime $to): array
    {
        $from = $from ? (clone $from)->setTime(0, 0, 0) : null;
        $to = $to ? (clone $to)->setTime(23, 59, 59) : null;
        $cacheKey = 'report.periodicActsStats.v3.' . ($from?->format('Ymd') ?? '') . '.' . ($to?->format('Ymd') ?? '');

        return $this->remember($cacheKey, 180, function () use ($from, $to) {
            $qb = $this->acteRepo->createQueryBuilder('a')
                ->select('a.type', 'a.description', 'SUM(COALESCE(a.quantite, 1)) AS total', 'COUNT(fa.id) AS insuranceCount')
                ->innerJoin('a.consultation', 'c')
                ->innerJoin('c.patient', 'p')
                ->leftJoin('c.factureAssurance', 'fa')
                ->andWhere('p.deletedAt IS NULL');

            if ($from) {
                $qb->andWhere('c.CreatedAt >= :from')->setParameter('from', $from);
            }
            if ($to) {
                $qb->andWhere('c.CreatedAt <= :to')->setParameter('to', $to);
            }

            $rows = $qb
                ->groupBy('a.type', 'a.description')
                ->orderBy('total', 'DESC')
                ->getQuery()
                ->getArrayResult();

            $settings = $this->globalSettingsService->getGeneralSettings();
            $categories = $settings['soinsCategories'] ?? [];
            $soinsList = $settings['soinsList'] ?? [];

            $descriptionToCategoryId = [];
            foreach ($soinsList as $soin) {
                if (!is_array($soin)) {
                    continue;
                }
                $description = trim((string) ($soin['description'] ?? ''));
                if ($description === '') {
                    continue;
                }
                $categorieId = $soin['categorieId'] ?? null;
                $descriptionToCategoryId[$description] = is_string($categorieId) && $categorieId !== ''
                    ? $categorieId
                    : null;
            }

            $stats = [];
            foreach ($rows as $row) {
                // Only catalogue "type" counts; free-text descriptions are ignored.
                $label = trim((string) ($row['type'] ?? ''));
                if ($label === '' || !array_key_exists($label, $descriptionToCategoryId)) {
                    continue;
                }

                $count = (int) ($row['total'] ?? 0);
                $insuranceCount = (int) ($row['insuranceCount'] ?? 0);
                $isInsuranceDominant = $insuranceCount > 0;
                $displayLabel = $isInsuranceDominant ? ($label . ' (Assurance)') : $label;

                $stats[$displayLabel] = [
                    'label' => $displayLabel,
                    'baseLabel' => $label,
                    'value' => ($stats[$displayLabel]['value'] ?? 0) + $count,
                ];
            }

            $categoryBuckets = [];
            foreach ($categories as $category) {
                if (!is_array($category)) {
                    continue;
                }
                $id = trim((string) ($category['id'] ?? ''));
                $nom = trim((string) ($category['nom'] ?? ''));
                if ($id === '' || $nom === '') {
                    continue;
                }
                $categoryBuckets[$id] = [
                    'id' => $id,
                    'label' => $nom,
                    'total' => 0,
                    'items' => [],
                ];
            }

            $autresBucket = [
                'id' => null,
                'label' => 'Autres',
                'total' => 0,
                'items' => [],
            ];

            foreach ($stats as $entry) {
                $baseLabel = (string) ($entry['baseLabel'] ?? $entry['label'] ?? '');
                if (!array_key_exists($baseLabel, $descriptionToCategoryId)) {
                    continue;
                }

                $categorieId = $descriptionToCategoryId[$baseLabel];
                $item = [
                    'label' => (string) $entry['label'],
                    'value' => (int) $entry['value'],
                ];

                if ($categorieId !== null && isset($categoryBuckets[$categorieId])) {
                    $categoryBuckets[$categorieId]['items'][] = $item;
                    $categoryBuckets[$categorieId]['total'] += $item['value'];
                } else {
                    $autresBucket['items'][] = $item;
                    $autresBucket['total'] += $item['value'];
                }
            }

            $allConfigured = [];
            foreach ($categories as $category) {
                if (!is_array($category)) {
                    continue;
                }
                $id = trim((string) ($category['id'] ?? ''));
                if ($id === '' || !isset($categoryBuckets[$id])) {
                    continue;
                }
                $allConfigured[] = $categoryBuckets[$id];
            }
            if ($autresBucket['total'] > 0 || $autresBucket['items'] || !$allConfigured) {
                $allConfigured[] = $autresBucket;
            }

            return ['categories' => $allConfigured];
        });
    }

    public function periodicConsultations(?DateTime $from, ?DateTime $to): array
    {
        $from = $from ? (clone $from)->setTime(0, 0, 0) : null;
        $to = $to ? (clone $to)->setTime(23, 59, 59) : null;
        $cacheKey = 'report.periodicConsultations.v3.' . ($from?->format('Ymd') ?? '') . '.' . ($to?->format('Ymd') ?? '');

        return $this->remember($cacheKey, 180, function () use ($from, $to) {
            $qb = $this->consultRepo->createQueryBuilder('c')
                ->select('COUNT(c.id) AS total')
                // Payante = ticket de consultation, ou consultation assurée ouverte comme payante.
                // La facture d'actes ne suffit pas : une consultation gratuite peut en avoir une.
                ->addSelect('SUM(CASE WHEN pay.id IS NOT NULL OR fa.isConsultationPayante = true THEN 1 ELSE 0 END) AS paid')
                ->innerJoin('c.patient', 'cp')
                ->leftJoin('c.paiement', 'pay')
                ->leftJoin('c.factureAssurance', 'fa')
                ->andWhere('cp.deletedAt IS NULL');

            if ($from) $qb->andWhere('c.CreatedAt >= :from')->setParameter('from', $from);
            if ($to)   $qb->andWhere('c.CreatedAt <= :to')->setParameter('to', $to);

            $result = $qb->getQuery()->getSingleResult();

            $total = (int)$result['total'];
            $paid = (int)$result['paid'];

            return [
                'total' => $total,
                'paid' => $paid,
                'free' => $total - $paid,
                // Ajoute totalAmount, averageAmount, topActs selon besoin
            ];
        });
    }

    public function periodicAppointments(?DateTime $from, ?DateTime $to): array
    {
        $from = $from ? (clone $from)->setTime(0, 0, 0) : null;
        $to = $to ? (clone $to)->setTime(23, 59, 59) : null;
        $cacheKey = 'report.periodicAppointments.' . ($from?->format('Ymd') ?? '') . '.' . ($to?->format('Ymd') ?? '');

        return $this->remember($cacheKey, 180, function () use ($from, $to) {
            $qb = $this->rdvRepo->createQueryBuilder('r')
                ->select('COUNT(r.id) AS total')
                ->addSelect('SUM(CASE WHEN r.statut = 0 THEN 1 ELSE 0 END) AS pending')
                ->addSelect('SUM(CASE WHEN r.statut = 1 THEN 1 ELSE 0 END) AS confirmed')
                ->addSelect('SUM(CASE WHEN r.statut = -2 THEN 1 ELSE 0 END) AS cancelled')
                ->innerJoin('r.patient', 'rp')
                ->andWhere('rp.deletedAt IS NULL');

            if ($from) $qb->andWhere('r.dateRdv >= :from')->setParameter('from', $from);
            if ($to)   $qb->andWhere('r.dateRdv <= :to')->setParameter('to', $to);

            $result = $qb->getQuery()->getSingleResult();

            $total = (int)$result['total'];

            return [
                'scheduled' => $total,
                'pending' => (int) ($result['pending'] ?? 0),
                'confirmed' => (int)$result['confirmed'],
                'cancelled' => (int)$result['cancelled'],
                'confirmationRate' => $total > 0 ? round(((int)$result['confirmed'] / $total) * 100) : 0,
            ];
        });
    }

    public function lowStockConsumables(): array
    {
        return $this->remember('report.lowStockConsumables', 180, function () {
            $items = $this->consommableRepo->createQueryBuilder('c')
                ->where('c.quantity < c.lowValue')
                ->getQuery()
                ->getResult();

            return array_map(fn(Consommable $item) => [
                'item' => $item->getNom(),
                'remaining' => $item->getQuantity(),
            ], $items);
        });
    }

    // ====================== POINT D'ENTRÉE PRINCIPAL ======================

    public function getReportsData(?string $period, ?string $customStart, ?string $customEnd, ?string $employeeId): array
    {
        $cacheKey = sprintf('report.data.%s.%s.%s.%s', $period ?? 'month', $customStart ?? 'none', $customEnd ?? 'none', $employeeId ?? 'all');

        return $this->remember($cacheKey, 180, function () use ($period, $customStart, $customEnd, $employeeId) {
            [$start, $end] = $this->resolveReportRange($period, $customStart, $customEnd);

            $doctorReports = $this->periodicDoctorReports($start, $end);
            $globalStats = $this->globalStats($start->format('Y-m-d'), $end->format('Y-m-d'));
            $consultStats = $this->periodicConsultations($start, $end);
            $appointmentStats = $this->periodicAppointments($start, $end);

            $employees = array_map(fn($d) => [
                'id' => $d['id'],
                'name' => $d['name'],
                'role' => 'Medecin',
                'consultations' => $d['consultations'],
                'patients' => $d['new_patients'] + $d['returning_patients'],
                'avgTime' => 0,
                'revenue' => round($d['revenue_total'] ?? $d['revenue']),
            ], $doctorReports['doctors']);

            if ($employeeId) {
                $employees = array_values(array_filter($employees, fn($e) => (string)$e['id'] === (string)$employeeId));
            }

            return [
                'employees' => $employees,
                'roles' => $this->employeesDistribution(),
                'finances' => [
                    'revenue' => round((float)($globalStats['revenueTotal'] ?? 0)),
                    'expenses' => round((float)($doctorReports['kpi']['totalSalaries'] ?? 0)),
                    'net' => round((float)($globalStats['revenueTotal'] ?? 0) - (float)($doctorReports['kpi']['totalSalaries'] ?? 0)),
                    'unpaidCount' => count(array_filter(array_column($doctorReports['doctors'], 'reliquat'), fn($v) => $v > 0)),
                    'unpaidAmount' => round(array_sum(array_column($doctorReports['doctors'], 'reliquat'))),
                    'capitalTotal' => round((float)($globalStats['capitalTotal'] ?? 0)),
                ],
                'revenueTrend' => $this->buildRevenueTrend($start, $end),
                'patients' => $this->buildPatientsReport(),
                'appointmentsTrend' => $this->buildAppointmentsTrend($start, $end),
                'attendanceRate' => $appointmentStats['confirmationRate'] ?? 0,
                'noShows' => $appointmentStats['cancelled'] ?? 0,
            ];
        });
    }
}
