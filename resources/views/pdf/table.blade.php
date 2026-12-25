<!DOCTYPE html>
<html><head><meta charset="utf-8"><style>
body{font-family:'DejaVu Sans',sans-serif;font-size:9px;color:#0f2336}
h1{font-size:16px;margin:0}.sub{color:#666;margin:3px 0 12px}
table{width:100%;border-collapse:collapse}th{background:#0f2336;color:#fff;text-align:left;padding:6px}
td{padding:5px 6px;border-bottom:1px solid #e5e5e0}.n{text-align:right}
</style></head><body>
<h1>{{ $title }}</h1><div class="sub">{{ $shop }} · {{ $sub }}</div>
<table><thead><tr>@foreach ($columns as $c)<th>{{ $c }}</th>@endforeach</tr></thead><tbody>
@forelse ($rows as $r)<tr>@foreach ($r as $v)<td @class(['n' => is_float($v)])>{{ is_float($v) ? number_format($v, 2) : $v }}</td>@endforeach</tr>
@empty<tr><td colspan="{{ count($columns) }}">Is samay me koi record nahi hai.</td></tr>
@endforelse
</tbody></table></body></html>
