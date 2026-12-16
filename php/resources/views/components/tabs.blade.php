@props(['items' => [], 'active' => null])
{{-- Вкладки-ссылки («таблетки»): :items="[url => подпись]". Не помещаются — справа/слева появляются стрелки прокрутки --}}
<div class="tabs-wrap" x-data="tabsNav">
    <button type="button" class="tabs-arrow tabs-arrow-left" x-show="left" x-cloak @click="go(-1)" aria-label="←"><x-icon name="chevron-left" /></button>
    <nav x-ref="nav" {{ $attributes->merge(['class' => 'tabs']) }}>
        @foreach ($items as $href => $label)
            @php($on = $active === $href || ($active === null && url()->current() === url($href)))
            <a href="{{ $href }}" @class(['tab', 'tab-active' => $on]) @if ($on) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>
    <button type="button" class="tabs-arrow tabs-arrow-right" x-show="right" x-cloak @click="go(1)" aria-label="→"><x-icon name="chevron-right" /></button>
</div>
