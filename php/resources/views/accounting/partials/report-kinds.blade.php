@php $kinds = ['turnover', 'itpark', 'ndfl']; @endphp
<div class="mb-4 flex flex-wrap items-center gap-2" role="tablist" aria-label="{{ t('accounting.report.type') }}">
    @foreach ($kinds as $k)
        <a href="/accounting/tax-report?type={{ $k }}&period={{ $period }}" role="tab" aria-selected="{{ $kind === $k ? 'true' : 'false' }}"
           @class(['btn', 'btn-primary' => $kind === $k, 'btn-secondary' => $kind !== $k])>{{ t('accounting.report.kind.'.$k) }}</a>
    @endforeach
</div>
