<?php

namespace App\Console\Commands;

use App\Services\Campus\Aulas\SincronizarAulasVirtualesService;
use Illuminate\Console\Command;

class SincronizarAulasVirtuales extends Command
{
    protected $signature = 'campus:sincronizar-aulas';

    protected $description = 'Crea aulas elegibles y actualiza su ciclo de vida';

    public function handle(SincronizarAulasVirtualesService $servicio): int
    {
        $resultado = $servicio->ejecutar();

        $this->info("Aulas creadas: {$resultado['creadas']}; estados actualizados: {$resultado['actualizadas']}.");

        return self::SUCCESS;
    }
}
