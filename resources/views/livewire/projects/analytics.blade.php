@use('App\Queries\Analytics\AppAnalyticsQuery')
@use('Illuminate\Support\Number')

<div class="h-full overflow-y-auto p-4">
    <div class="mx-auto max-w-3xl space-y-6">
        <div class="space-y-1">
            <flux:heading size="lg" level="2">Análises</flux:heading>
            <flux:text>Quem abriu a versão publicada. Não conta quem participa do projeto.</flux:text>
        </div>

        @if (! $this->liveUrl)
            <x-empty-state icon="chart-bar" heading="Nada publicado ainda"
                :text="$project->kind === App\Enums\ProjectKind::Deck ? 'Publique a apresentação para medir as visitas.' : 'Publique o app para medir as visitas.'" />
        @else
            @php($data = $this->analytics)

            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:link :href="$this->liveUrl" target="_blank" variant="subtle" class="inline-flex min-w-0 items-center gap-1 text-sm">
                    <span class="truncate">{{ str($this->liveUrl)->after('://') }}</span>
                    <flux:icon.arrow-top-right-on-square variant="micro" class="shrink-0" />
                </flux:link>
                <flux:select variant="listbox" size="sm" class="w-44" wire:model.live="days" aria-label="Período">
                    @foreach ($this::PERIODS as $period)
                        <flux:select.option :value="$period">Últimos {{ $period }} dias</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:card class="space-y-5">
                @if ($data->departments !== [])
                    <flux:tabs wire:model.live="department" size="sm" scrollable scrollable:fade>
                        <flux:tab name="">Todos</flux:tab>
                        @foreach ($data->departments as $tab)
                            <flux:tab :name="$tab['name']" wire:key="department-{{ $tab['name'] }}">
                                {{ $tab['name'] === AppAnalyticsQuery::OTHERS ? 'Outros' : $tab['name'] }}
                                <span class="text-zinc-400 tabular-nums dark:text-zinc-500">{{ Number::format($tab['visits'], locale: app()->getLocale()) }}</span>
                            </flux:tab>
                        @endforeach
                    </flux:tabs>
                @endif

                <div class="flex flex-wrap items-end justify-between gap-4">
                    <dl class="flex gap-8">
                        @foreach ($this->metrics as $field => $label)
                            <div wire:key="total-{{ $field }}">
                                <dt class="text-sm text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                                <dd @class(['tabular-nums font-semibold', 'text-3xl text-zinc-800 dark:text-white' => $field === $metric, 'text-xl text-zinc-500 dark:text-zinc-400 mt-2' => $field !== $metric])>
                                    {{ Number::format($data->total($field), locale: app()->getLocale()) }}
                                </dd>
                                @if ($field === 'people' && $data->anonymous > 0)
                                    <dd class="text-xs text-zinc-500 dark:text-zinc-400 tabular-nums">+ {{ Number::format($data->anonymous, locale: app()->getLocale()) }} sem login</dd>
                                @endif
                            </div>
                        @endforeach
                    </dl>
                    <flux:select variant="listbox" size="sm" class="w-44" wire:model.live="metric" aria-label="Métrica do gráfico">
                        @foreach ($this->metrics as $field => $label)
                            <flux:select.option :value="$field">{{ $label }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                @if ($data->pageViews === 0)
                    <x-empty-state icon="chart-bar" heading="Nenhuma visita nos últimos {{ $days }} dias"
                        text="Apps e apresentações publicados antes das Análises começam a contar na próxima versão publicada." />
                @else
                    <flux:chart :value="$data->days" class="aspect-[3/1]" wire:key="chart-{{ $metric }}-{{ $days }}-{{ $department }}">
                        <flux:chart.svg>
                            <flux:chart.area :field="$metric" curve="none" class="text-accent/10" />
                            <flux:chart.line :field="$metric" curve="none" class="text-accent" />
                            <flux:chart.axis axis="x" field="date" :format="['day' => 'numeric', 'month' => 'short', 'timeZone' => 'UTC']">
                                <flux:chart.axis.tick />
                                <flux:chart.axis.line />
                            </flux:chart.axis>
                            <flux:chart.axis axis="y" :tick-values="$this->yTicks">
                                <flux:chart.axis.grid />
                                <flux:chart.axis.tick />
                            </flux:chart.axis>
                            <flux:chart.cursor />
                        </flux:chart.svg>
                        <flux:chart.tooltip>
                            <flux:chart.tooltip.heading field="date" :format="['weekday' => 'short', 'day' => 'numeric', 'month' => 'long', 'timeZone' => 'UTC']" />
                            <flux:chart.tooltip.value :field="$metric" :label="$this->metrics[$metric]" />
                        </flux:chart.tooltip>
                    </flux:chart>
                @endif
            </flux:card>

            @if ($this->showsPages && $data->pages !== [])
                <flux:card class="space-y-3">
                    <div class="flex items-center justify-between">
                        <flux:heading>Páginas</flux:heading>
                        <flux:text size="sm">Vistas</flux:text>
                    </div>
                    <ol class="divide-y divide-zinc-100 dark:divide-white/5">
                        @foreach ($data->pages as $page)
                            <li class="flex items-center justify-between gap-4 py-2 text-sm" wire:key="page-{{ $page['path'] }}">
                                <span class="truncate font-mono text-zinc-700 dark:text-zinc-300">{{ $page['path'] }}</span>
                                <span class="shrink-0 tabular-nums text-zinc-500 dark:text-zinc-400">{{ Number::format($page['views'], locale: app()->getLocale()) }}</span>
                            </li>
                        @endforeach
                    </ol>
                </flux:card>
            @endif
        @endif
    </div>
</div>
