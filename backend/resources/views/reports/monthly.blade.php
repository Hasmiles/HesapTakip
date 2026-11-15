@php
    $tl = fn ($v) => number_format((float) $v, 2, ',', '.') . ' TL';
@endphp
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Aylık Rapor · {{ $r['label'] }}</title>
<style>
    @page { margin: 28px 32px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #14232B; }
    h1 { font-size: 18px; margin: 0 0 2px; }
    h2 { font-size: 12.5px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #D5DDE1; }
    .muted { color: #55666F; }
    table { width: 100%; border-collapse: collapse; }
    th, td { padding: 4px 6px; text-align: left; border-bottom: 1px solid #EBEFF1; }
    th { font-size: 9px; text-transform: uppercase; color: #55666F; background: #F5F7F8; }
    td.n, th.n { text-align: right; }
    .kpis td { border: 1px solid #D5DDE1; padding: 8px; width: 25%; vertical-align: top; }
    .kpis .v { font-size: 14px; font-weight: bold; }
    .pos { color: #1F7A3A; }
    .neg { color: #C0362C; }
    .two td { vertical-align: top; border: 0; padding: 0; }
</style>
</head>
<body>
    <h1>Aylık Rapor · {{ $r['label'] }}</h1>
    <div class="muted">{{ \Carbon\Carbon::parse($r['start_date'])->format('d.m.Y') }} – {{ \Carbon\Carbon::parse($r['end_date'])->format('d.m.Y') }} · Oluşturulma: {{ now()->format('d.m.Y H:i') }}</div>

    <h2>Özet</h2>
    <table class="kpis">
        <tr>
            <td><div class="muted">Toplam gelir</div><div class="v pos">{{ $tl($r['income']['total']) }}</div></td>
            <td><div class="muted">Gider</div><div class="v neg">{{ $tl($r['expenses']) }}</div></td>
            <td><div class="muted">Net kasa</div><div class="v {{ $r['net_cash'] >= 0 ? 'pos' : 'neg' }}">{{ $tl($r['net_cash']) }}</div></td>
            <td><div class="muted">Yazılan veresiye</div><div class="v">{{ $tl($r['debts_issued']) }}</div></td>
        </tr>
    </table>

    <h2>Gelir ve gider dökümü</h2>
    <table>
        <tr><td>Müşteri tahsilatları</td><td class="n">{{ $tl($r['income']['customer_payments']) }}</td></tr>
        @foreach ($r['income']['by_method'] as $m)
            <tr><td class="muted">&nbsp;&nbsp;{{ $m['label'] }} ({{ $m['count'] }} işlem)</td><td class="n muted">{{ $tl($m['total']) }}</td></tr>
        @endforeach
        <tr><td>Ek gelirler</td><td class="n">{{ $tl($r['income']['extra_incomes']) }}</td></tr>
        <tr><td>Giderler (kasa)</td><td class="n">{{ $tl($r['expenses']) }}</td></tr>
        <tr><td>Ödenen faturalar</td><td class="n">{{ $tl($r['bills_paid']) }}</td></tr>
        <tr><td>Kira, vergi, muhasebe</td><td class="n">{{ $tl($r['general_payments']) }}</td></tr>
        <tr><td>Malzeme alımları</td><td class="n">{{ $tl($r['material_purchases']) }}</td></tr>
        <tr><td>Tedarikçi ödemeleri</td><td class="n">{{ $tl($r['material_payments']) }}</td></tr>
        <tr><td><b>Müşterilerden toplam alacak (bugün)</b></td><td class="n"><b>{{ $tl($r['total_receivable']) }}</b></td></tr>
    </table>

    <table class="two"><tr>
        <td style="width:50%;padding-right:10px">
            <h2>En çok satan ürünler</h2>
            <table>
                <tr><th>Ürün</th><th class="n">Adet</th><th class="n">Tutar</th></tr>
                @forelse ($r['top_products'] as $p)
                    <tr><td>{{ $p['name'] }}</td><td class="n">{{ $p['quantity'] }}</td><td class="n">{{ $tl($p['revenue']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="muted">Bu ay adisyon yok.</td></tr>
                @endforelse
            </table>
        </td>
        <td style="width:50%;padding-left:10px">
            <h2>En çok borcu olanlar</h2>
            <table>
                <tr><th>Müşteri</th><th class="n">Borç</th></tr>
                @forelse ($r['top_debtors'] as $d)
                    <tr><td>{{ $d['name'] }}</td><td class="n">{{ $tl($d['balance']) }}</td></tr>
                @empty
                    <tr><td colspan="2" class="muted">Borçlu müşteri yok.</td></tr>
                @endforelse
            </table>
        </td>
    </tr></table>

    <h2>Gün gün</h2>
    <table>
        <tr><th>Tarih</th><th class="n">Tahsilat</th><th class="n">Ek gelir</th><th class="n">Gider</th><th class="n">Veresiye</th></tr>
        @foreach ($r['daily'] as $d)
            @if ($d['customer_payments'] || $d['extra_incomes'] || $d['expenses'] || $d['debts_issued'])
                <tr>
                    <td>{{ \Carbon\Carbon::parse($d['date'])->format('d.m.Y') }}</td>
                    <td class="n">{{ $tl($d['customer_payments']) }}</td>
                    <td class="n">{{ $tl($d['extra_incomes']) }}</td>
                    <td class="n">{{ $tl($d['expenses']) }}</td>
                    <td class="n">{{ $tl($d['debts_issued']) }}</td>
                </tr>
            @endif
        @endforeach
    </table>
</body>
</html>
