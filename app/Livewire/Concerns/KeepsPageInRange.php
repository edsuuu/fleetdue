<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;

trait KeepsPageInRange
{
    /**
     * A última linha da página pode sair dela (excluir, concluir, filtrar). Sem voltar para a
     * última página que existe, a tela diria que não há registro e esconderia a paginação.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return LengthAwarePaginator<int, TModel>
     */
    private function paginateInRange(Builder $query, int $perPage = 20): LengthAwarePaginator
    {
        $page = $query->paginate($perPage);

        if ($page->isNotEmpty() || $page->currentPage() === 1) {
            return $page;
        }

        $this->setPage($page->lastPage());

        return $query->paginate($perPage);
    }
}
