<?php

namespace App\Policies;

use App\Models\AulaVirtual;
use App\Models\User;
use App\Services\Campus\Aulas\AutorizarAulaVirtualService;

class AulaVirtualPolicy
{
    public function __construct(
        private readonly AutorizarAulaVirtualService $autorizacion
    ) {}

    public function view(User $user, AulaVirtual $aula): bool
    {
        return $this->autorizacion->puedeVer($user, $aula);
    }

    public function manage(User $user, AulaVirtual $aula): bool
    {
        return $this->autorizacion->puedeGestionar($user, $aula);
    }

    public function manageSections(User $user, AulaVirtual $aula): bool
    {
        return $this->autorizacion->puedeGestionarSecciones($user, $aula);
    }
}
