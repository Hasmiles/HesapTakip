<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MonthlyReport;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private readonly MonthlyReport $report)
    {
    }

    /**
     * Aylık rapor verisi. `?month=2026-11`, verilmezse içinde bulunulan ay.
     */
    public function monthly(Request $request): JsonResponse
    {
        $month = MonthlyReport::parseMonth($request->input('month'));

        return response()->json($this->report->build($month));
    }

    /**
     * Haftalık rapor (pazartesi–pazar). `?week=2026-12-10` o tarihin haftası, verilmezse bu hafta.
     */
    public function weekly(Request $request): JsonResponse
    {
        $request->validate(['week' => 'nullable|date_format:Y-m-d']);

        return response()->json($this->report->buildWeek(MonthlyReport::parseWeek($request->input('week'))));
    }

    /**
     * Raporu indirmek için 10 dakika geçerli, imzalı bir bağlantı üretir.
     * Telefon bu bağlantıyı tarayıcıda açar; tarayıcı token taşımadığı için
     * dosya rotası token yerine imzayla korunur.
     */
    public function link(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'month' => ['nullable', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'format' => 'required|in:pdf,csv',
        ]);

        $month = MonthlyReport::parseMonth($validated['month'] ?? null);

        $url = URL::temporarySignedRoute('reports.monthly.download', now()->addMinutes(10), [
            'month' => $month->format('Y-m'),
            'format' => $validated['format'],
        ]);

        return response()->json(['url' => $url]);
    }

    public function download(Request $request): Response
    {
        $month = MonthlyReport::parseMonth($request->input('month'));
        $data = $this->report->build($month);
        $filename = 'hesap-rapor-' . $data['month'];

        if ($request->input('format') === 'csv') {
            return response($this->toCsv($data), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}.csv\"",
            ]);
        }

        return Pdf::loadView('reports.monthly', ['r' => $data])
            ->setPaper('a4')
            ->download($filename . '.pdf');
    }

    /**
     * Excel'in Türkçe ayarlarıyla doğrudan açılabilen CSV: UTF-8 BOM,
     * noktalı virgül ayraç, virgüllü ondalık.
     */
    private function toCsv(array $r): string
    {
        $money = fn ($v) => number_format((float) $v, 2, ',', '');
        $rows = [];

        $rows[] = ['Aylık Rapor', $r['label']];
        $rows[] = [];
        $rows[] = ['Özet', 'Tutar (TL)'];
        $rows[] = ['Müşteri tahsilatları', $money($r['income']['customer_payments'])];
        foreach ($r['income']['by_method'] as $m) {
            $rows[] = ['  ' . $m['label'], $money($m['total'])];
        }
        $rows[] = ['Ek gelirler', $money($r['income']['extra_incomes'])];
        $rows[] = ['Toplam gelir', $money($r['income']['total'])];
        $rows[] = ['Giderler', $money($r['expenses'])];
        $rows[] = ['Net kasa', $money($r['net_cash'])];
        $rows[] = ['Yazılan veresiye', $money($r['debts_issued'])];
        $rows[] = ['Ödenen faturalar', $money($r['bills_paid'])];
        $rows[] = ['Kira, vergi, muhasebe', $money($r['general_payments'])];
        $rows[] = ['Malzeme alımları', $money($r['material_purchases'])];
        $rows[] = ['Tedarikçi ödemeleri', $money($r['material_payments'])];
        $rows[] = ['Toplam alacak (bugün)', $money($r['total_receivable'])];
        $rows[] = [];

        $rows[] = ['En çok satan ürünler', 'Adet', 'Tutar (TL)'];
        foreach ($r['top_products'] as $p) {
            $rows[] = [$p['name'], $p['quantity'], $money($p['revenue'])];
        }
        $rows[] = [];

        $rows[] = ['En çok borcu olanlar', 'Telefon', 'Borç (TL)'];
        foreach ($r['top_debtors'] as $d) {
            $rows[] = [$d['name'], $d['phone'] ?? '', $money($d['balance'])];
        }
        $rows[] = [];

        $rows[] = ['Tarih', 'Tahsilat', 'Ek gelir', 'Gider', 'Yazılan veresiye'];
        foreach ($r['daily'] as $d) {
            $rows[] = [
                $d['date'],
                $money($d['customer_payments']),
                $money($d['extra_incomes']),
                $money($d['expenses']),
                $money($d['debts_issued']),
            ];
        }

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        foreach ($rows as $row) {
            fputcsv($handle, $row, ';', '"', '');
        }
        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }
}
