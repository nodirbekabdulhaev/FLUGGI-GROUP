@extends('layouts.app')
@section('title', t('shoots.title'))
@section('content')
    @php
        $color = ['PROPOSED' => 'bg-warning/15 text-warning border-warning/40', 'CONFIRMED' => 'bg-success/15 text-success border-success/40', 'DONE' => 'bg-muted text-muted-foreground border-border'];
        $badge = ['PROPOSED' => 'yellow', 'CONFIRMED' => 'green', 'DONE' => 'gray'];
        $gridStart = $first->startOfWeek(\Carbon\CarbonInterface::MONDAY);
        $gridEnd = $first->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SUNDAY);
        $byDate = $shoots->groupBy(fn ($s) => $s->date->toDateString());
        $today = now()->toDateString();
    @endphp
    <div x-data="shootPage()">
    <x-page-header :title="t('shoots.title')" :subtitle="t('shoots.subtitle')">
        <button type="button" class="btn btn-primary" @click="openNew(@js($today))"><x-icon name="plus" /> {{ $isApprover ? t('shoots.new') : t('shoots.propose') }}</button>
    </x-page-header>
    @include('shoots.partials.tabs', ['active' => '/shoots'])

    <div class="mb-3 flex items-center justify-between">
        <a class="btn btn-outline btn-sm" href="/shoots?month={{ $prev }}"><x-icon name="chevron-left" /></a>
        <h2 class="text-lg font-semibold">{{ \Carbon\CarbonImmutable::parse($first)->locale(app()->getLocale())->translatedFormat('LLLL Y') }}</h2>
        <a class="btn btn-outline btn-sm" href="/shoots?month={{ $next }}"><x-icon name="chevron-right" /></a>
    </div>
    <div class="card overflow-x-auto">
        <div class="grid min-w-[44rem] grid-cols-7 border-b text-center text-xs font-medium text-muted-foreground">
            @foreach (range(1, 7) as $wd)<div class="px-2 py-2">{{ t('schedules.weekdays.'.$wd) }}</div>@endforeach
        </div>
        <div class="grid min-w-[44rem] grid-cols-7">
            @for ($day = $gridStart; $day->lte($gridEnd); $day = $day->addDay())
                @php $key = $day->toDateString(); $inMonth = $day->format('Y-m') === $month; @endphp
                <div @class(['min-h-28 cursor-pointer border-b border-r p-1.5 text-xs transition-colors hover:bg-muted/40', 'bg-muted/20 text-muted-foreground' => ! $inMonth, 'ring-2 ring-inset ring-primary/40' => $key === $today]) @click="openNew(@js($key))">
                    <div class="mb-1 font-medium">{{ $day->day }}</div>
                    @foreach (($byDate[$key] ?? collect()) as $s)
                        <div class="mb-1 truncate rounded border px-1.5 py-0.5 {{ $color[$s->status] ?? '' }}" title="{{ $s->title }} · {{ $s->location }}">{{ substr((string) $s->start_time, 0, 5) }} {{ $s->title }}@if ($s->recurrence === 'WEEKLY') ↻@endif</div>
                    @endforeach
                </div>
            @endfor
        </div>
    </div>
    <p class="mt-2 flex flex-wrap gap-3 text-xs text-muted-foreground">
        <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-warning"></span>{{ t('shoots.status.PROPOSED') }}</span>
        <span class="inline-flex items-center gap-1"><span class="size-2.5 rounded-full bg-success"></span>{{ t('shoots.status.CONFIRMED') }}</span>
        <span>↻ {{ t('shoots.repeats') }}</span>
    </p>

    <h2 class="mb-3 mt-8 text-base font-semibold">{{ t('shoots.upcoming') }}</h2>
    @if ($upcoming->isEmpty())
        <div class="card"><x-empty icon="camera" :title="t('shoots.empty')">{{ t('shoots.emptyText') }}</x-empty></div>
    @else
        <div class="grid gap-3 lg:grid-cols-2">
            @foreach ($upcoming as $s)
                @php $short = $isApprover && $s->status === 'PROPOSED' ? \App\Services\Shoots\ShootService::equipmentShortage($s) : []; @endphp
                <x-card>
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold">{{ $s->title }} @if ($s->recurrence === 'WEEKLY')<span title="{{ t('shoots.repeats') }}">↻</span>@endif</p>
                            <p class="text-sm text-muted-foreground">{{ d($s->date) }} · {{ $s->timeLabel() }}@if ($s->location) · {{ $s->location }}@endif</p>
                        </div>
                        <x-badge :color="$badge[$s->status]">{{ t('shoots.status.'.$s->status) }}</x-badge>
                    </div>
                    @if ($s->note)<p class="mt-2 whitespace-pre-line text-sm">{{ $s->note }}</p>@endif
                    @if ($s->equipment->isNotEmpty())
                        <div class="mt-2 flex flex-wrap gap-1.5">@foreach ($s->equipment as $e)<span class="rounded-full border px-2 py-0.5 text-xs">{{ $e->name }}@if ($e->pivot->qty > 1) × {{ $e->pivot->qty }}@endif</span>@endforeach</div>
                    @endif
                    @if ($short)<p class="mt-2 flex items-start gap-1 text-xs text-danger"><x-icon name="alert" class="size-3.5 shrink-0" />{{ t('shoots.shortage') }}: {{ collect($short)->map(fn ($v, $k) => $k.' ('.$v.')')->implode(', ') }}</p>@endif
                    <p class="mt-2 text-xs text-muted-foreground">{{ t('shoots.proposedBy') }}: {{ $s->proposedBy?->full_name ?? '—' }}@if ($s->decidedBy && $s->status === 'CONFIRMED') · {{ t('shoots.confirmedBy') }}: {{ $s->decidedBy->full_name }}@endif</p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        @if ($isApprover && $s->status === 'PROPOSED')
                            <form method="POST" action="/shoots/{{ $s->id }}/decide">@csrf<input type="hidden" name="decision" value="confirm"><button class="btn btn-primary btn-sm">{{ t('shoots.confirm') }}</button></form>
                            <button type="button" class="btn btn-outline btn-sm" @click="rejectId = @js($s->id); $dispatch('open-modal', 'shoot-reject')">{{ t('shoots.reject') }}</button>
                        @endif
                        @if ($isApprover || $s->proposed_by_id === $me)
                            <form method="POST" action="/shoots/{{ $s->id }}/cancel" data-confirm="{{ t('shoots.cancelConfirm') }}">@csrf<button class="btn btn-ghost btn-sm text-danger">{{ t('shoots.cancel') }}</button></form>
                            @if ($s->series_id)<form method="POST" action="/shoots/{{ $s->id }}/cancel" data-confirm="{{ t('shoots.cancelSeriesConfirm') }}">@csrf<input type="hidden" name="series" value="1"><button class="btn btn-ghost btn-sm text-danger">{{ t('shoots.cancelSeries') }}</button></form>@endif
                        @endif
                    </div>
                </x-card>
            @endforeach
        </div>
    @endif

    <x-modal name="shoot-new" :title="$isApprover ? t('shoots.new') : t('shoots.propose')" size="max-w-2xl" :open="old('_form') === 'shoot' && $errors->any()">
        <form method="POST" action="/shoots" class="space-y-4">@csrf
            <input type="hidden" name="_form" value="shoot">
            @unless ($isApprover)<p class="text-sm text-muted-foreground">{{ t('shoots.proposeHint') }}</p>@endunless
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2"><label class="label" for="sh-title">{{ t('shoots.fieldTitle') }}<span class="text-danger"> *</span></label><input id="sh-title" name="title" class="input" maxlength="191" required value="{{ old('title') }}">@error('title')<p class="error">{{ $message }}</p>@enderror</div>
                <div><label class="label" for="sh-loc">{{ t('shoots.location') }}</label><input id="sh-loc" name="location" class="input" maxlength="191" value="{{ old('location') }}"></div>
                <div><label class="label" for="sh-date">{{ t('shoots.date') }}<span class="text-danger"> *</span></label><input id="sh-date" type="date" name="date" class="input" required x-model="date" @change="loadDay()">@error('date')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <div>
                <div class="mb-1 flex items-center justify-between"><p class="label !mb-0">{{ t('shoots.slots') }}<span class="text-danger"> *</span></p>
                    <button type="button" class="btn btn-outline btn-sm" :disabled="! slots.length || slots.some(s => s.busy)" @click="all()">{{ t('shoots.allDay') }}</button></div>
                <div class="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
                    <template x-for="s in slots" :key="s.index">
                        <button type="button" class="rounded-md border px-2 py-1.5 text-xs transition-colors" :disabled="s.busy"
                            :class="s.busy ? 'cursor-not-allowed border-danger/30 bg-danger/10 text-danger' : (inRange(s.index) ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-muted')"
                            :title="s.busy ? s.title : (s.proposals ? @js(t('shoots.slotProposals')) + ': ' + s.proposals : '')" @click="pick(s.index)">
                            <span x-text="s.from + '–' + s.to"></span><span x-show="s.busy" class="block truncate" x-text="s.title"></span>
                        </button>
                    </template>
                </div>
                <input type="hidden" name="from" :value="from"><input type="hidden" name="to" :value="to">
                <p class="hint" x-text="from ? (from + '–' + to) : @js(t('shoots.slotsHint'))"></p>
                @error('from')<p class="error">{{ $message }}</p>@enderror
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div><label class="label" for="sh-repeat">{{ t('shoots.repeat') }}</label>
                    <select id="sh-repeat" name="repeat" class="input" x-model="repeat"><option value="NONE">{{ t('shoots.repeatNone') }}</option><option value="WEEKLY">{{ t('shoots.repeatWeekly') }}</option></select></div>
                <div x-show="repeat === 'WEEKLY'" x-cloak><label class="label" for="sh-until">{{ t('shoots.until') }}</label><input id="sh-until" type="date" name="until" class="input" value="{{ old('until') }}"><p class="hint">{{ t('shoots.untilHint') }}</p>@error('until')<p class="error">{{ $message }}</p>@enderror</div>
            </div>
            <div>
                <p class="label">{{ t('shoots.equipmentNeeded') }}</p>
                @if ($equipment->isEmpty())<p class="hint">{{ t('shoots.noEquipment') }}</p>@else
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($equipment as $e)
                            <label class="flex items-center justify-between gap-2 rounded-md border px-3 py-1.5 text-sm"><span class="min-w-0 truncate">{{ $e->name }}<span class="block text-xs text-muted-foreground">{{ t('shoots.available') }}: {{ $e->quantity }}</span></span>
                                <input type="number" name="equipment[{{ $e->id }}]" min="0" max="{{ $e->quantity }}" value="{{ old('equipment.'.$e->id, 0) }}" class="input h-8 w-16 py-0 text-center" aria-label="{{ $e->name }}"></label>
                        @endforeach
                    </div>
                @endif
            </div>
            <div><label class="label" for="sh-note">{{ t('shoots.note') }}</label><textarea id="sh-note" name="note" rows="2" class="input" maxlength="2000">{{ old('note') }}</textarea></div>
            <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'shoot-new')">{{ t('common.cancel') }}</button>
                <button class="btn btn-primary" :disabled="! from">{{ $isApprover ? t('shoots.create') : t('shoots.send') }}</button></div>
        </form>
    </x-modal>

    @if ($isApprover)
        <x-modal name="shoot-reject" :title="t('shoots.reject')">
            <form method="POST" :action="'/shoots/' + rejectId + '/decide'" class="space-y-4">@csrf
                <input type="hidden" name="decision" value="reject">
                <div><label class="label" for="sh-rej">{{ t('shoots.rejectReason') }}</label><textarea id="sh-rej" name="note" rows="3" class="input" maxlength="1000"></textarea></div>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'shoot-reject')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('shoots.reject') }}</button></div>
            </form>
        </x-modal>
    @endif
    </div>
    <script>
        window.shootPage = () => ({
            date: @js(old('date', '')), repeat: @js(old('repeat', 'NONE')), slots: [], a: null, b: null, rejectId: '',
            get from() { return this.a === null ? '' : this.slots[Math.min(this.a, this.b ?? this.a)].from; },
            get to() { return this.a === null ? '' : this.slots[Math.max(this.a, this.b ?? this.a)].to; },
            inRange(i) { return this.a !== null && i >= Math.min(this.a, this.b ?? this.a) && i <= Math.max(this.a, this.b ?? this.a); },
            pick(i) {
                if (this.a === null || this.b !== null) { this.a = i; this.b = null; return; }
                const lo = Math.min(this.a, i), hi = Math.max(this.a, i);
                if (this.slots.slice(lo, hi + 1).some(s => s.busy)) { this.a = i; return; }
                this.b = i;
            },
            all() { if (this.slots.length && !this.slots.some(s => s.busy)) { this.a = 0; this.b = this.slots.length - 1; } },
            async loadDay() {
                this.a = null; this.b = null;
                if (!this.date) { this.slots = []; return; }
                try { const r = await fetch('/shoots/day?date=' + this.date, { headers: { Accept: 'application/json' } }); this.slots = (await r.json()).slots; } catch (e) { this.slots = []; }
            },
            openNew(d) { this.date = d; this.loadDay(); this.$dispatch('open-modal', 'shoot-new'); },
            init() { if (this.date) this.loadDay(); },
        });
    </script>
@endsection
