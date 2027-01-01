<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class DepurarVinculosSesion extends Command
{
    protected $signature = 'edma:vinculos-expirados {--aplicar : Retirar un lote de hasta 500 vínculos vencidos}';

    protected $description = 'Cuenta los vínculos vencidos. Sin --aplicar no modifica datos.';

    public function handle(): int
    {
        $limite = now()->format('Y-m-d H:i:s.u');
        $vencidos = DB::table('vinculos_sesion')->where('expira_en', '<=', $limite);
        if (! $this->option('aplicar')) {
            $this->info('Vínculos vencidos: '.$vencidos->count());

            return self::SUCCESS;
        }

        $cantidad = $vencidos->orderBy('expira_en')->orderBy('id')->limit(500)->delete();
        $this->info('Vínculos vencidos retirados: '.$cantidad);

        return self::SUCCESS;
    }
}
