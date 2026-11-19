<?php
declare(strict_types=1);

namespace DairyMitra\Controllers;

use DairyMitra\Core\Request;
use DairyMitra\Core\Response;
use DairyMitra\Services\ReportService;

/**
 * ReportController: Live MySQL Dairy Reports & CSV Exports (/api/v1/reports/*)
 */
class ReportController
{
    private ReportService $reportService;

    public function __construct(?ReportService $reportService = null)
    {
        $this->reportService = $reportService ?? new ReportService();
    }

    public function daily(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $date = $this->validDate((string) $request->query('date', date('Y-m-d')), date('Y-m-d'));
        $report = $this->reportService->getPeriodReport($farmerId, $date, $date);
        Response::success('Daily report generated successfully.', $report);
    }

    public function weekly(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $toDate = $this->validDate((string) $request->query('to_date', date('Y-m-d')), date('Y-m-d'));
        $defaultFrom = date('Y-m-d', strtotime($toDate . ' -6 days'));
        $fromDate = $this->validDate((string) $request->query('from_date', $defaultFrom), $defaultFrom);

        $report = $this->reportService->getPeriodReport($farmerId, $fromDate, $toDate);
        Response::success('Weekly report generated successfully.', $report);
    }

    public function monthly(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $monthParam = (string) $request->query('month', date('Y-m'));
        if (preg_match('/^\d{4}-\d{2}$/', $monthParam) !== 1) {
            $monthParam = date('Y-m');
        }
        $fromDate = $monthParam . '-01';
        $toDate = date('Y-m-t', strtotime($fromDate));

        $report = $this->reportService->getPeriodReport($farmerId, $fromDate, $toDate);
        Response::success('Monthly report generated successfully.', $report);
    }

    public function summary(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $fromDate = $this->validDate((string) $request->query('from_date', date('Y-m-01')), date('Y-m-01'));
        $toDate = $this->validDate((string) $request->query('to_date', date('Y-m-d')), date('Y-m-d'));

        $report = $this->reportService->getPeriodReport($farmerId, $fromDate, $toDate);
        Response::success('Report summary generated successfully.', $report);
    }

    public function exportCsv(Request $request): void
    {
        $farmerId = $request->farmerId();
        if ($farmerId === null) {
            Response::error('Farmer account required.', 403);
            return;
        }

        $fromDate = $this->validDate((string) $request->query('from_date', date('Y-m-01')), date('Y-m-01'));
        $toDate = $this->validDate((string) $request->query('to_date', date('Y-m-d')), date('Y-m-d'));

        $csv = $this->reportService->buildCsvExport($farmerId, $fromDate, $toDate);
        Response::csv("dairymitra_report_{$fromDate}_to_{$toDate}.csv", $csv['headers'], $csv['rows']);
    }

    private function validDate(string $candidate, string $fallback): string
    {
        $dt = \DateTimeImmutable::createFromFormat('Y-m-d', $candidate);
        return ($dt && $dt->format('Y-m-d') === $candidate) ? $candidate : $fallback;
    }
}
