@extends('layouts.app')
@section('title', t('shoots.tabs.equipment'))
@section('content')
    <div x-data="{ id: null, f: { name: '', category: '', quantity: 1, note: '', is_active: true } }">
    <x-page-header :title="t('shoots.tabs.equipment')" :subtitle="t('shoots.equipmentSubtitle')">
        @if ($isApprover)<button type="button" class="btn btn-primary" @click="id = null; f = { name: '', category: '', quantity: 1, note: '', is_active: true }; $dispatch('open-modal', 'equipment-edit')"><x-icon name="plus" /> {{ t('shoots.addEquipment') }}</button>@endif
    </x-page-header>
    @include('shoots.partials.tabs', ['active' => '/shoots/equipment'])

    @if ($items->isEmpty())
        <div class="card"><x-empty icon="camera" :title="t('shoots.noEquipmentTitle')">{{ t('shoots.noEquipmentText') }}</x-empty></div>
    @else
        <x-table>
            <thead><tr><th>{{ t('shoots.eqName') }}</th><th>{{ t('shoots.eqCategory') }}</th><th class="text-right">{{ t('shoots.eqQty') }}</th><th>{{ t('shoots.eqNote') }}</th>@if ($isApprover)<th></th>@endif</tr></thead>
            <tbody>
            @foreach ($items as $e)
                <tr @class(['opacity-50' => ! $e->is_active])>
                    <td class="font-medium">{{ $e->name }}@if (! $e->is_active) <span class="text-xs font-normal text-muted-foreground">· {{ t('shoots.eqInactive') }}</span>@endif</td>
                    <td>{{ $e->category ?: '—' }}</td><td class="text-right tabular-nums">{{ $e->quantity }}</td><td class="max-w-xs text-sm text-muted-foreground">{{ $e->note ?: '—' }}</td>
                    @if ($isApprover)
                        <td class="whitespace-nowrap text-right">
                            <button type="button" class="btn btn-ghost btn-icon" aria-label="{{ t('common.edit') }}" @click="id = @js($e->id); f = @js(['name' => $e->name, 'category' => $e->category ?? '', 'quantity' => $e->quantity, 'note' => $e->note ?? '', 'is_active' => (bool) $e->is_active]); $dispatch('open-modal', 'equipment-edit')"><x-icon name="edit" /></button>
                            <form method="POST" action="/shoots/equipment/{{ $e->id }}" class="inline" data-confirm="{{ t('shoots.eqDeleteConfirm') }}">@csrf @method('DELETE')<button class="btn btn-ghost btn-icon" aria-label="{{ t('common.delete') }}"><x-icon name="trash" /></button></form>
                        </td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </x-table>
    @endif

    @if ($isApprover)
        <x-modal name="equipment-edit" :title="t('shoots.tabs.equipment')">
            <form method="POST" :action="id ? '/shoots/equipment/' + id : '/shoots/equipment'" class="space-y-4">@csrf
                <template x-if="id"><input type="hidden" name="_method" value="PUT"></template>
                <div><label class="label" for="eq-name">{{ t('shoots.eqName') }}<span class="text-danger"> *</span></label><input id="eq-name" name="name" class="input" maxlength="191" required x-model="f.name"></div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div><label class="label" for="eq-cat">{{ t('shoots.eqCategory') }}</label><input id="eq-cat" name="category" class="input" maxlength="60" x-model="f.category" placeholder="{{ t('shoots.eqCategoryHint') }}"></div>
                    <div><label class="label" for="eq-qty">{{ t('shoots.eqQty') }}<span class="text-danger"> *</span></label><input id="eq-qty" name="quantity" type="number" min="0" max="9999" class="input" required x-model="f.quantity"></div>
                </div>
                <div><label class="label" for="eq-note">{{ t('shoots.eqNote') }}</label><textarea id="eq-note" name="note" rows="2" class="input" maxlength="1000" x-model="f.note"></textarea></div>
                <input type="hidden" name="is_active" value="0">
                <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" :checked="f.is_active" @change="f.is_active = $event.target.checked"> {{ t('shoots.eqActive') }}</label>
                <div class="flex justify-end gap-2"><button type="button" class="btn btn-outline" @click="$dispatch('close-modal', 'equipment-edit')">{{ t('common.cancel') }}</button><button class="btn btn-primary">{{ t('common.save') }}</button></div>
            </form>
        </x-modal>
    @endif
    </div>
@endsection
