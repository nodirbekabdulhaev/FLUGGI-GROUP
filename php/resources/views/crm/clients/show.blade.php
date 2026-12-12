@extends('layouts.app')
@section('title', $client->name)
@section('content')
    @include('crm.partials.errors')
@php
    $canEdit = can('client.update');
    $req = $requisites;
    $reqFields = [['legalName', true], ['inn', false], ['oked', false], ['director', false], ['directorPosition', false], ['signerGenitive', true],
        ['basis', false], ['vatCode', false], ['address', true], ['phone', false], ['bank', false], ['mfo', false], ['account', false]];
    $projectsSlot = view()->exists('projects.partials.client-projects') && can('project.read');
@endphp
    <a href="{{ route('crm.clients.index') }}" class="mb-4 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><x-icon name="arrow-left" /> {{ t('clients.title') }}</a>
    <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-xs text-muted-foreground">{{ \App\Support\Format::code('C', $client->number) }} · {{ t('crm.clientType.'.$client->type) }}</p>
            @if (! empty($client->requisites['inn']))<p class="mt-0.5 flex items-center gap-1 text-xs text-muted-foreground">{{ t('clients.inn') }}: @include('crm.partials.inn', ['inn' => $client->requisites['inn']])</p>@endif
            <h1 class="break-words text-xl font-semibold tracking-tight sm:text-2xl">{{ $client->name }}</h1>
            <p class="mt-1 text-sm text-muted-foreground">{{ t('clients.dealsCount', ['count' => $dealsCount, 'open' => $openDealsCount]) }} · {{ $client->owner?->full_name }}</p>
        </div>
        <div class="flex flex-wrap gap-2" x-data>
            <button type="button" class="btn btn-outline btn-sm" x-data x-on:click="$dispatch('open-modal', 'record-task')"><x-icon name="list" /> {{ t('todos.assignTask') }}</button>
            @if (can('deal.create'))<button type="button" class="btn btn-primary btn-sm" x-on:click="$dispatch('open-modal', 'deal-create')"><x-icon name="plus" /> {{ t('clients.newDeal') }}</button>@endif
            @if ($canEdit)<button type="button" class="btn btn-outline btn-sm" x-on:click="$dispatch('open-modal', 'client-edit')"><x-icon name="edit" /> {{ t('crm.common.edit') }}</button>@endif
            @if ($deleteImpact !== null)
                {{-- Только CEO: клиент удаляется вместе с лидами, сделками и проектами; оплаты и история остаются --}}
                <form method="POST" action="{{ route('crm.clients.destroy', $client->id) }}"
                      data-confirm="{{ t('clients.deleteConfirm', ['name' => $client->name, 'leads' => $deleteImpact['leads'], 'deals' => $deleteImpact['deals'], 'projects' => $deleteImpact['projects']]) }}">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline btn-sm text-danger"><x-icon name="trash" /> {{ t('crm.common.delete') }}</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card card-body mb-6">
        @include('crm.partials.details', ['rows' => [
            [t('crm.fields.phone'), $client->phone], [t('crm.fields.email'), $client->email], [t('crm.fields.telegram'), $client->telegram],
            [t('crm.fields.website'), $client->website], [t('crm.fields.industry'), $client->industry],
            [t('crm.fields.city'), collect([$client->city, $client->country])->filter()->implode(', ')],
            [t('crm.fields.source'), $client->source?->label()], [t('crm.fields.team'), $client->team?->name],
            [t('crm.fields.createdAt'), dt($client->created_at)],
            [t('crm.fields.comment'), $client->comment],
        ]])
    </div>

    @includeIf('analytics.partials.client-insight', ['client' => $client])

    <div x-data="{ tab: (location.hash || '#deals').slice(1) }" x-on:hashchange.window="tab = (location.hash || '#deals').slice(1)">
        <nav class="tabs">
            @foreach (array_filter([
                'deals' => t('clients.deals').' ('.$deals->count().')', 'contacts' => t('clients.contacts').' ('.$client->contacts->count().')',
                'requisites' => t('requisites.tab'), 'tasks' => t('leads.tabs.tasks'), 'activity' => t('leads.tabs.activity'), 'comments' => t('leads.tabs.comments'),
                'meetings' => $meetings !== null ? t('meetings.title').' ('.$meetings->count().')' : null,
                'proposals' => $proposals !== null ? t('nav.proposals').' ('.$proposals->count().')' : null,
                'contracts' => $contracts !== null ? t('nav.contracts').' ('.$contracts->count().')' : null,
                'projects' => $projectsSlot ? t('leads.tabs.projects') : null,
            ]) as $key => $label)
                <a href="#{{ $key }}" class="tab" :class="tab === '{{ $key }}' && 'tab-active'" data-tab="{{ $key }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="card">
            <div x-show="tab === 'deals'">
                @if ($deals->isEmpty())
                    <x-empty :title="t('clients.noDeals')" />
                @else
                    <ul class="divide-y">
                        @foreach ($deals as $d)
                            <li><a href="{{ route('crm.deals.show', $d->id) }}" class="flex flex-wrap items-center gap-3 px-5 py-3 hover:bg-primary-soft/40">
                                <div class="min-w-0 flex-1"><p class="font-medium">{{ $d->title }}</p><p class="text-xs text-muted-foreground">{{ \App\Support\Format::code('D', $d->number) }} · {{ $d->owner?->full_name }}</p></div>
                                @if ($d->status === 'OPEN') @include('crm.partials.stage', ['stage' => $d->stage]) @else @include('crm.partials.status', ['status' => $d->status, 'kind' => 'deal']) @endif
                                <span class="font-medium sm:w-36 sm:text-right">{{ money($d->amount, $d->currency) }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div x-show="tab === 'contacts'" x-cloak>
                @if ($canEdit)
                    <div class="border-b p-4"><button type="button" class="btn btn-outline btn-sm" x-data
                        x-on:click="$dispatch('contact-edit', { url: @js(route('crm.contacts.store', $client->id)), method: 'POST', full_name: '', position: '', phone: '', telegram: '', whatsapp: '', instagram: '', email: '', is_primary: false }); $dispatch('open-modal', 'contact')"><x-icon name="plus" /> {{ t('clients.addContact') }}</button></div>
                @endif
                @if ($client->contacts->isEmpty())
                    <x-empty :title="t('clients.noContacts')" />
                @else
                    <ul class="divide-y">
                        @foreach ($client->contacts as $ct)
                            <li class="flex items-center gap-3 px-5 py-3 text-sm">
                                <div class="min-w-0 flex-1">
                                    <p class="flex items-center gap-1.5 font-medium">{{ $ct->full_name }}@if ($ct->is_primary)<x-badge color="yellow">{{ t('clients.primary') }}</x-badge>@endif</p>
                                    <p class="break-words text-muted-foreground">{{ collect([$ct->position, $ct->phone, $ct->telegram, $ct->whatsapp, $ct->instagram, $ct->email])->filter()->implode(' · ') }}</p>
                                </div>
                                @if ($canEdit)
                                    <button type="button" class="btn btn-ghost btn-icon" aria-label="{{ t('crm.common.edit') }}" x-data
                                        x-on:click="$dispatch('contact-edit', @js(['url' => route('crm.contacts.update', $ct->id), 'method' => 'PUT'] + collect($ct->only(['full_name', 'position', 'phone', 'telegram', 'whatsapp', 'instagram', 'email']))->map(fn ($v) => $v ?? '')->all() + ['is_primary' => $ct->is_primary])); $dispatch('open-modal', 'contact')"><x-icon name="edit" /></button>
                                    <form method="POST" action="{{ route('crm.contacts.destroy', $ct->id) }}" data-confirm="{{ t('crm.common.deleteConfirm', ['name' => $ct->full_name]) }}">@csrf @method('DELETE')
                                        <button class="btn btn-ghost btn-icon" aria-label="{{ t('crm.common.delete') }}"><x-icon name="trash" /></button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
            <div x-show="tab === 'requisites'" x-cloak class="card-body">
                @if ($req)
                    @include('crm.partials.details', ['rows' => collect($reqFields)->map(fn ($f) => [t('requisites.'.$f[0]), $req[$f[0]] ?? null])->all()])
                @else
                    <x-empty :title="t('requisites.empty')">{{ t('requisites.emptyText') }}</x-empty>
                @endif
                @if ($canEdit)
                    <div class="mt-4"><button type="button" class="btn btn-outline btn-sm" x-data x-on:click="$dispatch('open-modal', 'requisites')"><x-icon name="edit" /> {{ $req ? t('requisites.edit') : t('requisites.fill') }}</button></div>
                @endif
            </div>
            <div x-show="tab === 'tasks'" x-cloak class="card-body">@include('todos.partials.record-tasks', ['column' => 'client_id', 'recordId' => $client->id])</div>
            <div x-show="tab === 'activity'" x-cloak class="card-body">@include('crm.partials.timeline')</div>
            <div x-show="tab === 'comments'" x-cloak class="card-body">@include('crm.partials.comments', ['target' => ['client_id' => $client->id]])</div>
            @if ($meetings !== null)
                {{-- Встречи клиента (по клиенту и его сделкам); доска «Слоты» — свободное время менеджеров --}}
                <div x-show="tab === 'meetings'" x-cloak class="card-body grid gap-4" data-section="client-meetings">
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('crm.meetings.board') }}" class="btn btn-outline btn-sm"><x-icon name="calendar" /> {{ t('meetings.slots') }}</a>
                        <a href="{{ route('crm.meetings.index') }}" class="btn btn-ghost btn-sm">{{ t('clients.allMeetings') }}</a>
                    </div>
                    @include('crm.partials.meetings', ['meetings' => $meetings, 'target' => null, 'canCreate' => false])
                </div>
            @endif
            @if ($proposals !== null)
                <div x-show="tab === 'proposals'" x-cloak data-section="client-proposals">
                    @if ($proposals->isEmpty())
                        <x-empty icon="file" :title="t('sales.proposals.empty')" />
                    @else
                        <ul class="divide-y divide-border/70">
                            @foreach ($proposals as $p)
                                <li><a href="{{ route('crm.deals.show', $p->deal_id) }}#proposals" class="flex flex-wrap items-center gap-3 px-5 py-3 hover:bg-primary-soft/40">
                                    <div class="min-w-0 flex-1"><p class="font-medium">{{ \App\Services\Sales\Numbers::proposal($p->number) }} · {{ $p->title }}</p>
                                        <p class="text-xs text-muted-foreground">{{ \App\Services\Sales\Numbers::deal($p->deal?->number) }} · {{ $p->deal?->title }}@if ($p->manager) · {{ $p->manager->full_name }}@endif</p></div>
                                    @include('sales.partials.badge', ['kind' => 'proposalStatus', 'status' => $p->status])
                                    <span class="font-medium tabular-nums sm:w-36 sm:text-right">{{ money($p->total, $p->currency) }}</span>
                                </a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            @if ($contracts !== null)
                <div x-show="tab === 'contracts'" x-cloak data-section="client-contracts">
                    @if ($contracts->isEmpty())
                        <x-empty icon="file" :title="t('sales.contracts.empty')" />
                    @else
                        <ul class="divide-y divide-border/70">
                            @foreach ($contracts as $c)
                                <li><a href="{{ route('crm.deals.show', $c->deal_id) }}#contracts" class="flex flex-wrap items-center gap-3 px-5 py-3 hover:bg-primary-soft/40">
                                    <div class="min-w-0 flex-1"><p class="font-medium">{{ \App\Services\Sales\Numbers::contract($c->number) }}</p>
                                        <p class="text-xs text-muted-foreground">{{ t('sales.contracts.from', ['date' => d($c->contract_date)]) }} · {{ \App\Services\Sales\Numbers::deal($c->deal?->number) }} · {{ $c->deal?->title }}</p></div>
                                    @include('sales.partials.badge', ['kind' => 'contractStatus', 'status' => $c->status])
                                    <span class="text-right text-sm tabular-nums sm:w-44"><span class="block font-medium">{{ money($c->amount, $c->currency) }}</span><span class="block text-xs text-muted-foreground">{{ t('sales.contracts.paid') }}: {{ money($c->paid_uzs) }}</span></span>
                                </a></li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif
            @if ($projectsSlot)<div x-show="tab === 'projects'" x-cloak>@includeIf('projects.partials.client-projects', ['client' => $client])</div>@endif
        </div>
    </div>

    @if ($canEdit)
        <x-modal name="client-edit" :title="t('clients.editTitle')" size="max-w-2xl" :open="$errors->any() && old('_form') === 'client-edit'">
            @include('crm.clients.form', ['client' => $client])
        </x-modal>
        <x-modal name="contact" :title="t('clients.contact')">
            <form method="POST" class="grid gap-4" x-data="{ c: { url: '', method: 'POST' } }" x-on:contact-edit.window="c = $event.detail" :action="c.url">
                @csrf <input type="hidden" name="_method" :value="c.method">
                @foreach (['full_name' => 'contactName', 'position' => 'position', 'phone' => 'phone', 'telegram' => 'telegram', 'whatsapp' => 'whatsapp', 'instagram' => 'instagram', 'email' => 'email'] as $field => $label)
                    <div><label class="label" for="ct-{{ $field }}">{{ t('crm.fields.'.$label) }}@if ($field === 'full_name')<span class="text-danger"> *</span>@endif</label>
                        <input id="ct-{{ $field }}" name="{{ $field }}" class="input" x-model="c.{{ $field }}" @if ($field === 'full_name') required maxlength="120" @endif></div>
                @endforeach
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_primary" value="1" class="size-4" x-model="c.is_primary"> {{ t('clients.primary') }}</label>
                <div class="flex justify-end gap-2">
                    <button type="button" class="btn btn-outline" x-on:click="$dispatch('close-modal', 'contact')">{{ t('common.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ t('common.save') }}</button>
                </div>
            </form>
        </x-modal>
        <x-modal name="requisites" :title="t('requisites.title')" size="max-w-2xl" :open="$errors->any() && old('_form') === 'requisites'">
            <form method="POST" action="{{ url('/clients/'.$client->id.'/requisites') }}" class="grid gap-4 sm:grid-cols-2">
                @csrf @method('PUT') <input type="hidden" name="_form" value="requisites">
                @php $defaults = ['legalName' => $client->name, 'directorPosition' => 'Директор', 'basis' => 'Устава', 'phone' => $client->phone]; @endphp
                @foreach ($reqFields as [$key, $wide])
                    <x-field :name="$key" :class="$wide ? 'sm:col-span-2' : ''" :label="t('requisites.'.$key)" :value="$req[$key] ?? ($defaults[$key] ?? '')"
                             :hint="in_array($key, ['signerGenitive', 'basis'], true) ? t('requisites.'.$key.'Hint') : null"
                             :inputmode="in_array($key, ['inn', 'mfo', 'account'], true) ? 'numeric' : null" />
                @endforeach
                <div class="flex justify-end gap-2 sm:col-span-2">
                    <button type="button" class="btn btn-outline" x-on:click="$dispatch('close-modal', 'requisites')">{{ t('requisites.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ t('requisites.save') }}</button>
                </div>
            </form>
        </x-modal>
    @endif
    @if (can('deal.create'))
        <x-modal name="deal-create" :title="t('deals.createTitle')" :open="$errors->any() && old('_form') === 'deal-create'">
            @include('crm.deals.form', ['deal' => null, 'fixedClient' => $client])
        </x-modal>
    @endif
    @include('todos.partials.record-task-modal', ['column' => 'client_id', 'recordId' => $client->id, 'back' => route('crm.clients.show', $client->id, false).'#tasks'])
@endsection
