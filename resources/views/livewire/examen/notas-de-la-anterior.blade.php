{{-- Una nota aclaratoria puede corregir justo lo que se trae: se avisa y se enlaza. --}}
@if (($anterior?->notas_count ?? 0) > 0)
    <p class="mt-1 text-sm font-medium">Esa historia tiene notas aclaratorias. <a class="underline" target="_blank" href="{{ route('hc.ver', $anterior) }}">Revíselas antes de confirmar</a>.</p>
@endif
