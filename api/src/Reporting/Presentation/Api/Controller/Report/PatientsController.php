<?php

namespace App\Reporting\Presentation\Api\Controller\Report;

use App\Reporting\Application\Service\PatientDemographics;
use App\Reporting\Application\Service\ReportService;
use DateTimeImmutable;
use InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/report', name: 'api_report_')]
class PatientsController extends AbstractController
{
    public function __construct(
        private ReportService $reportService,
    ) {}

    #[Route('/global/patients', name: 'global_stats_patients', methods: ['GET'])]
    public function globalPatients(): JsonResponse
    {
        return $this->json($this->reportService->globalPatients());
    }

    #[Route('/global/patient-referrals', name: 'global_patient_referrals', methods: ['GET'])]
    public function globalPatientReferrals(): JsonResponse
    {
        return $this->json($this->reportService->globalPatientReferrals());
    }

    #[Route('/periodic/patient-demographics', name: 'periodic_patient_demographics', methods: ['GET'])]
    #[IsGranted('ROLE_ADMIN')]
    public function patientDemographics(Request $request): JsonResponse
    {
        $from = self::parseDate($request->query->getString('from'));
        $to = self::parseDate($request->query->getString('to'));
        if (!$from || !$to || $from > $to) {
            return $this->json(['error' => 'Sélectionnez une période valide au format AAAA-MM-JJ.'], 400);
        }

        $rows = $request->query->getString('rows', 'age');
        $columns = $request->query->getString('columns') ?: null;
        try {
            PatientDemographics::validateAxes($rows, $columns);
            $ageCuts = PatientDemographics::parseAgeCuts($request->query->get('ageCuts'));
        } catch (InvalidArgumentException $error) {
            return $this->json(['error' => $error->getMessage()], 400);
        }

        return $this->json($this->reportService->patientDemographics($from, $to->setTime(23, 59, 59), $rows, $columns, $ageCuts));
    }

    private static function parseDate(string $input): ?DateTimeImmutable
    {
        if (!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $input)) return null;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $input);

        return $date && $date->format('Y-m-d') === $input ? $date : null;
    }

    #[Route('/periodic/patients', name: 'periodic_patients', methods: ['GET'])]
    public function periodicPatients(Request $request): JsonResponse
    {
        $from = $request->query->get('from');
        $to   = $request->query->get('to');

        $fromDate = $from ? \DateTime::createFromFormat('Y-m-d', $from) : null;
        $toDate   = $to   ? \DateTime::createFromFormat('Y-m-d', $to)   : null;

        if (($from && !$fromDate) || ($to && !$toDate)) {
            return $this->json(
                ['error' => 'Invalid date format. Use YYYY-MM-DD for both "from" and "to".'],
                400
            );
        }
        $fromDate?->setTime(0, 0, 0);
        $toDate?->setTime(23, 59, 59);
        return $this->json($this->reportService->periodicPatients($fromDate, $toDate));
    }
}
