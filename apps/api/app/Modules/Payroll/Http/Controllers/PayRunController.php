<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Http\Controllers;

use App\Modules\Payroll\Http\Requests\UndoPayRunRequest;
use App\Modules\Payroll\Models\Employee;
use App\Modules\Payroll\Services\BankFile;
use App\Modules\Payroll\Services\Emp201;
use App\Modules\Payroll\Services\PayRuns;
use App\Modules\Payroll\Services\Payslips;
use App\Modules\Payroll\Services\TaxCertificatePdf;
use App\Modules\Payroll\Services\TaxCertificates;
use App\Support\Http\ProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Pay runs and payslips (Sprint 37C, ADR-0104). */
final readonly class PayRunController
{
    public function __construct(private PayRuns $runs, private Payslips $payslips, private BankFile $bank, private Emp201 $emp201, private TaxCertificates $certificates,
        private TaxCertificatePdf $certificatePdf) {}

    public function index(Request $request): JsonResponse
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];

        return response()->json(['data' => array_map(PayRuns::summary(...), $this->runs->list($company))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'frequency' => ['required', Rule::in(['monthly', 'fortnightly', 'weekly'])], 'pay_date' => ['required', 'date_format:Y-m-d']]);
        $run = $this->runs->create((string) $data['company_id'], (string) $data['frequency'], (string) $data['pay_date']);

        return response()->json(['data' => $this->runs->show($run)], 201);
    }

    public function show(string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->find($run))]);
    }

    public function updateLine(Request $request, string $line): JsonResponse
    {
        $data = $request->validate([
            'hours' => ['nullable', 'integer', 'between:0,400'], 'overtime_hours' => ['nullable', 'numeric', 'between:0,200'], 'double_hours' => ['nullable', 'numeric', 'between:0,200'],
            'extras' => ['nullable', 'array', 'max:20'], 'extras.*.item_id' => ['required', 'uuid'], 'extras.*.amount_minor' => ['required', 'integer', 'min:1', 'max:100000000000'],
        ]);
        $inputs = array_filter(['hours' => isset($data['hours']) ? (int) $data['hours'] : null, 'overtime_hours' => (float) ($data['overtime_hours'] ?? 0), 'double_hours' => (float) ($data['double_hours'] ?? 0),
            'extras' => array_map(static fn (array $x): array => ['item_id' => (string) $x['item_id'], 'amount_minor' => (int) $x['amount_minor']], array_values((array) ($data['extras'] ?? [])))],
            static fn ($v): bool => $v !== null);
        $run = $this->runs->updateLine($this->runs->line($line), $inputs);

        return response()->json(['data' => $this->runs->show($run)]);
    }

    public function refresh(string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->refresh($this->runs->find($run)))]);
    }

    public function finalise(string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->finalise($this->runs->find($run)))]);
    }

    /**
     * Undo a finalised pay run: it's a draft again and its books entry is reversed. Refused, with the reason,
     * once payslips were emailed, the bank file was downloaded, the EMP201 was submitted, or a later run exists.
     *
     * @response array{data: array<string, mixed>}
     */
    public function undo(UndoPayRunRequest $request, string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->undo($this->runs->find($run), $request->reason()))]);
    }

    public function askApproval(string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->askApproval($this->runs->find($run)))]);
    }

    public function withdrawApproval(string $run): JsonResponse
    {
        return response()->json(['data' => $this->runs->show($this->runs->withdrawApproval($this->runs->find($run)))]);
    }

    public function destroy(string $run): JsonResponse
    {
        $this->runs->remove($this->runs->find($run));

        return response()->json(null, 204);
    }

    public function mine(): JsonResponse
    {
        return response()->json(['data' => $this->payslips->mine()]);
    }

    public function payslip(string $line): JsonResponse
    {
        return response()->json(['data' => $this->payslips->show($this->runs->line($line))]);
    }

    public function pdf(string $line): Response
    {
        [$bytes, $name] = $this->payslips->pdf($this->runs->line($line));

        return response($bytes, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '/', '\\'], '', $name).'"',
            'Cache-Control' => 'private, no-store']);
    }

    public function bankSummary(string $run): JsonResponse
    {
        return response()->json(['data' => $this->bank->summary($this->runs->find($run))]);
    }

    public function bankFile(string $run): Response
    {
        [$csv, $name] = $this->bank->csv($this->runs->find($run));

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.str_replace(['"', '/', '\\'], '', $name).'"',
            'Cache-Control' => 'private, no-store']);
    }

    public function emp201(Request $request): JsonResponse
    {
        $company = (string) $request->validate(['company_id' => ['required', 'uuid']])['company_id'];

        return response()->json(['data' => $this->emp201->months($company)]);
    }

    public function emp201Submitted(Request $request, string $period): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'prn' => ['required', 'string', 'max:30']]);
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
            abort(404);
        }
        $this->emp201->markSubmitted((string) $data['company_id'], $period, (string) $data['prn']);

        return response()->json(['data' => collect($this->emp201->months((string) $data['company_id']))->firstWhere('period', $period)]);
    }

    public function emp501(Request $request): JsonResponse
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'year' => ['required', 'integer', 'between:2020,2100'], 'kind' => ['required', Rule::in(['interim', 'annual'])]]);

        return response()->json(['data' => $this->certificates->reconciliation((string) $data['company_id'], (int) $data['year'], (string) $data['kind'])]);
    }

    public function emp501File(Request $request): Response
    {
        $data = $request->validate(['company_id' => ['required', 'uuid'], 'year' => ['required', 'integer', 'between:2020,2100'], 'kind' => ['required', Rule::in(['interim', 'annual'])],
            'test' => ['sometimes', 'boolean']]);
        [$csv, $name] = $this->certificates->file((string) $data['company_id'], (int) $data['year'], (string) $data['kind'], (bool) ($data['test'] ?? false));

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'private, no-store']);
    }

    public function myCertificates(): JsonResponse
    {
        return response()->json(['data' => $this->certificates->mine()]);
    }

    public function certificatePdf(string $employee, int $year): Response
    {
        $e = Employee::query()->find($employee) ?? throw new ProblemException(404, 'not-found', 'Not found', 'That tax certificate isn’t here.');
        $c = $this->certificates->forEmployee($e, $year) ?? throw new ProblemException(404, 'not-found', 'Not found', 'There’s no pay in that tax year.');
        $name = 'Tax certificate '.$year.' '.$c['employee_number'].'.pdf';

        return response($this->certificatePdf->render($c, $year), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store']);
    }
}
