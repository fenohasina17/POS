<?php

namespace App\Models\Traits;

use App\Models\DeletedRecord;

/**
 * Le Central doit retirer l'enregistrement de ses rapports. Supprimer donc les
 * modèles un à un (each->delete()) : une suppression groupée, ou en cascade par
 * la base, ne passe pas ici.
 */
trait SignalsDeletion
{
    protected static function bootSignalsDeletion(): void
    {
        static::deleted(fn (self $model) => DeletedRecord::create([
            'resource' => 'deleted_' . $model->getTable(),
            'record'   => $model->only($model->deletionKeys()),
        ]));
    }

    /** Colonnes envoyées : de quoi désigner l'enregistrement sans ambiguïté. */
    protected function deletionKeys(): array
    {
        return ['id'];
    }
}
