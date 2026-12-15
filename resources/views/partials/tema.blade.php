@fluxAppearance
{{-- FonoCore abre en modo claro, aunque el equipo esté en oscuro (decisión del 15 dic 2026). Solo queda oscuro si la persona lo elige. --}}
<script>
    (() => {
        let elegido = null

        try {
            elegido = window.localStorage.getItem('flux.appearance')
        } catch {}

        if (elegido !== 'dark') {
            window.Flux.applyAppearance('light')
        }
    })()
</script>
