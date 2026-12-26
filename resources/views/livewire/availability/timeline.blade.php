<div @class(['strip' => ! is_null($rentalId)])>
    @if ($table === 'only')
        @if ($rows->isEmpty())
            <p class="soft">Nenhuma ocupação nos próximos {{ count($days) }} dias.</p>
        @else
            <x-occupations :rows="$rows" />
        @endif
    @elseif (! is_null($rentalId) && $rows->isNotEmpty())
        <x-timeline :days="$days" :rows="$rows->items()" :hours="$hours" :now="$now" strip />
    @elseif (! is_null($rentalId))
        <p class="timeline-none soft">Carro fora de circulação e sem ocupação nestes dias.</p>
    @else
        <section aria-labelledby="titulo-linha">
            <h2 id="titulo-linha" class="subtitle timeline-title">Linha do tempo, próximos {{ count($days) }} dias</h2>

            <p wire:loading.delay role="status" class="soft">Carregando…</p>

            @if ($rows->isEmpty() && ! is_null($vehicleIds))
                <p class="timeline-none soft">Nenhum carro para mostrar na linha do tempo.</p>
            @elseif ($rows->isEmpty())
                <x-empty title="Nenhum veículo na frota">
                    Cadastre o primeiro carro para acompanhar as reservas dele aqui.

                    <x-slot:actions>
                        <x-forms.button :href="route('fleet.index')" variant="outline">Ir para a frota</x-forms.button>
                    </x-slot:actions>
                </x-empty>
            @else
                <x-timeline :days="$days" :rows="$rows->items()" :hours="$hours" :now="$now" :paginated="$rows->hasPages()" />

                <div class="timeline-foot">
                    <ul class="timeline-legend" aria-label="Legenda">
                        <li><span class="status status-reserved">R: Reservada</span></li>
                        <li><span class="status status-open">N: Na rua</span></li>
                        <li><span class="status status-late">A: Atrasada</span></li>
                        <li><span class="status status-maintenance timeline-hatch">M: Manutenção</span></li>
                        <li><span class="status status-late">O: Oficina atrasada</span></li>
                        <li><span class="status status-closed">E: Encerrada</span></li>
                        <li class="soft"><span class="timeline-now-key" aria-hidden="true"></span>agora</li>
                    </ul>

                    @if ($rows->hasPages())
                        {{ $rows->links() }}
                    @endif

                    @if ($table === 'folded')
                        <details class="timeline-as-table" wire:ignore.self>
                            <summary>Ver em tabela</summary>

                            <x-occupations :rows="$rows" />
                        </details>
                    @endif
                </div>
            @endif
        </section>
    @endif
</div>
