{{-- ИНН клиента с кнопкой «Скопировать» --}}
@if (! empty($inn))
    <span class="inline-flex items-center gap-1 tabular-nums" x-data>{{ $inn }}
        <button type="button" class="btn btn-ghost btn-icon size-6" aria-label="{{ t('common.copy') }}" title="{{ t('common.copy') }}"
                @click.prevent.stop="navigator.clipboard.writeText(@js((string) $inn)).then(() => window.toast(@js(t('common.copied'))))"><x-icon name="copy" class="size-3.5" /></button></span>
@elseif (empty($quiet))
    <span class="text-muted-foreground">—</span>
@endif
