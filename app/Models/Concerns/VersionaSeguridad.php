<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

trait VersionaSeguridad
{
    // Los escritores institucionales usan instancias Eloquent, nunca actualizaciones
    // masivas que omitirían este control. La fila se bloquea hasta confirmar.
    protected function performUpdate(Builder $query)
    {
        if (! $this->isDirty(self::CAMPOS_SEGURIDAD)) {
            return parent::performUpdate($query);
        }

        return $this->getConnection()->transaction(function () use ($query) {
            $actual = $this->newQuery()->lockForUpdate()->findOrFail($this->getKey());

            foreach (self::CAMPOS_SEGURIDAD as $campo) {
                if ($this->isDirty($campo) && $this->$campo !== $actual->$campo) {
                    $this->setAttribute(self::VERSION_SEGURIDAD, $actual->getAttribute(self::VERSION_SEGURIDAD) + 1);
                    break;
                }
            }

            return parent::performUpdate($query);
        });
    }
}
