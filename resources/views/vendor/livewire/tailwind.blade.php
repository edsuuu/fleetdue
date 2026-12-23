<div>
    @if ($paginator->hasPages())
        <nav class="pagination" aria-label="Paginação">
            <button type="button" class="btn btn-outline" wire:click="previousPage('{{ $paginator->getPageName() }}')" @disabled($paginator->onFirstPage())>Anterior</button>
            <span class="soft">Página {{ $paginator->currentPage() }} de {{ $paginator->lastPage() }}</span>
            <button type="button" class="btn btn-outline" wire:click="nextPage('{{ $paginator->getPageName() }}')" @disabled(! $paginator->hasMorePages())>Próxima</button>
        </nav>
    @endif
</div>
