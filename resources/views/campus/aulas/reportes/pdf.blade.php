<!doctype html>
<html lang="es"><meta charset="utf-8">
<style>
body{font:9pt Helvetica;color:#123253}table{width:100%;border-collapse:collapse;table-layout:fixed}
th,td{padding:4px;border:1px solid #ccd8e2;word-wrap:break-word;text-align:left}
th{background:#11375f;color:white}thead{display:table-header-group}h2{border-bottom:3px solid #dbab38}
</style>
<h2>Campus EDMA · {{ reset($info) }}</h2>
@foreach(array_slice($info,1) as $campo=>$valor)<div><b>{{ $campo }}</b> {{ $valor }}</div>@endforeach
<br><table><thead><tr>@foreach($columnas as $titulo)<th>{{ $titulo }}</th>@endforeach</tr></thead>
<tbody>@foreach($filas as $fila)<tr>@foreach(array_keys($columnas) as $clave)<td>{{ $fila[$clave] ?? '—' }}</td>@endforeach</tr>@endforeach</tbody></table>
</html>