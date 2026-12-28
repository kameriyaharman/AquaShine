@php($m = fn ($x) => '₹'.number_format($x, 2))
<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
@page{margin:{{ $thermal ? '10px 12px' : '44px 48px' }}}
body{font-family:'DejaVu Sans',sans-serif;font-size:{{ $thermal ? '8px' : '11px' }};color:#0f2336}
h1{font-size:{{ $thermal ? '12px' : '20px' }};margin:0}.mut{color:#666}
table{width:100%;border-collapse:collapse}td{padding:{{ $thermal ? '2px 0' : '7px 0' }};border-bottom:1px solid #eee;vertical-align:top}.r{text-align:right}
.t td{font-weight:bold;font-size:{{ $thermal ? '11px' : '15px' }};border-top:2px solid #0f2336}
.box{border-top:1px dashed #999;border-bottom:1px dashed #999;padding:6px 0;margin:8px 0}
</style></head><body>
@if ($logo)<img src="{{ $logo }}" style="max-height:{{ $thermal ? '34px' : '64px' }};max-width:{{ $thermal ? '120px' : '220px' }};margin-bottom:6px"><br>@endif
<h1>{{ $i['shop']['name'] }}</h1>
<div class="mut">{{ $i['shop']['address'] }}@if ($i['shop']['phone']) · {{ $i['shop']['phone'] }}@endif</div>
@if ($i['shop']['gstin'])<div class="mut">GSTIN {{ $i['shop']['gstin'] }}</div>@endif
<div class="box"><b>{{ $i['shop']['gstin'] ? 'Tax Invoice' : 'Invoice' }} {{ $i['code'] }}</b> · {{ \Carbon\Carbon::parse($i['date'])->format('d M Y') }}<br>
{{ $i['customer'] }}@if ($i['plate']) · <b>{{ $i['plate'] }}</b> {{ $i['car'] }}@endif</div>
<table>
@foreach ($i['lines'] as $l)<tr><td>{{ $l['name'] }}</td><td class="r">{{ ! $l['amount'] && $i['total'] > 0 ? 'Included' : $m($l['amount']) }}</td></tr>@endforeach
@if ($i['package_discount'] > 0)<tr><td>Package used</td><td class="r">-{{ $m($i['package_discount']) }}</td></tr>@endif
@if ($i['discount'] > 0)<tr><td>Discount</td><td class="r">-{{ $m($i['discount']) }}</td></tr>@endif
<tr><td class="mut">Taxable value</td><td class="r">{{ $m($i['taxable']) }}</td></tr>
<tr><td class="mut">CGST {{ $i['gst_rate'] / 2 }}%</td><td class="r">{{ $m(round($i['gst'] / 2, 2)) }}</td></tr>
<tr><td class="mut">SGST {{ $i['gst_rate'] / 2 }}%</td><td class="r">{{ $m($i['gst'] - round($i['gst'] / 2, 2)) }}</td></tr>
@if ($i['gst_included'])<tr><td class="mut" colspan="2">Prices include GST</td></tr>@endif
@if ($i['round_off'] != 0)<tr><td class="mut">Round off</td><td class="r">{{ number_format($i['round_off'], 2) }}</td></tr>@endif
<tr class="t"><td>Total</td><td class="r">{{ $m($i['total']) }}</td></tr>
@foreach ($i['payments'] as $p)<tr><td class="mut">Paid · {{ strtoupper($p['mode']) }}</td><td class="r">{{ $m($p['amount']) }}</td></tr>@endforeach
@if ($i['due'] > 0)<tr><td><b>Due</b></td><td class="r"><b>{{ $m($i['due']) }}</b></td></tr>@endif
</table>
<p>@if ($i['package_left']){{ $i['package_left'] }}<br>@endif
@if ($i['next_due'])Next wash due: {{ \Carbon\Carbon::parse($i['next_due'])->format('d M Y') }}<br>@endif
<span class="mut">{{ $i['link'] }}</span></p>
</body></html>
