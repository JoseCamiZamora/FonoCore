import SignaturePad from 'signature_pad';

/*
| Firma en pantalla (HC-F1-06): signature_pad dentro de un componente Alpine. La firma viaja a Livewire como
| PNG (data-URI) solo al registrar; el servidor vuelve a comprobar que sea un PNG con trazo.
|
| Uso: <div x-data="firmaEnPantalla"> con <canvas x-ref="lienzo"> dentro. Expone "vacia", "borrar()" y "png()".
*/
document.addEventListener('alpine:init', () => {
    window.Alpine.data('firmaEnPantalla', () => ({
        pad: null,
        vacia: true,

        init() {
            this.pad = new SignaturePad(this.$refs.lienzo, {
                penColor: '#1b2430',
                backgroundColor: 'rgba(0,0,0,0)',
                minWidth: 0.8,
                maxWidth: 2.6,
            });
            this.pad.addEventListener('endStroke', () => {
                this.vacia = this.pad.isEmpty();
            });

            this.ajustar();
            this.alCambiarTamano = () => this.ajustar();
            window.addEventListener('resize', this.alCambiarTamano);
        },

        destroy() {
            window.removeEventListener('resize', this.alCambiarTamano);
            this.pad?.off();
        },

        // El lienzo se dibuja a la densidad de la pantalla para que el trazo no se vea borroso.
        ajustar() {
            const lienzo = this.$refs.lienzo;
            const densidad = Math.max(window.devicePixelRatio || 1, 1);
            const trazos = this.pad.toData();

            lienzo.width = lienzo.offsetWidth * densidad;
            lienzo.height = lienzo.offsetHeight * densidad;
            lienzo.getContext('2d').scale(densidad, densidad);
            this.pad.clear();
            this.pad.fromData(trazos);
            this.vacia = this.pad.isEmpty();
        },

        borrar() {
            this.pad.clear();
            this.vacia = true;
        },

        png() {
            return this.pad.isEmpty() ? '' : this.pad.toDataURL('image/png');
        },
    }));

    /*
    | Historia clínica abierta (HC-F3-01): guarda sola cada tantos segundos si hay cambios, y avisa si se va a
    | perder algo. Los métodos del componente Livewire que guardan devuelven true si se pudo.
    */
    window.Alpine.data('historiaClinica', (segundos) => ({
        sucio: false,
        guardando: false,
        fallo: false,
        enCurso: null,

        init() {
            this.reloj = setInterval(() => {
                if (this.sucio && !this.guardando) this.llamar('guardar');
            }, segundos * 1000);
        },

        destroy() {
            clearInterval(this.reloj);
        },

        cambio() {
            this.sucio = true;
        },

        // Lo que se escriba mientras se guarda vuelve a marcar "sucio" y se guarda en la siguiente vuelta.
        // Si ya hay un guardado en curso, espera a que termine: un clic en otra sección no se pierde.
        async llamar(metodo, ...datos) {
            while (this.guardando) await this.enCurso;

            this.guardando = true;
            this.enCurso = this.enviar(metodo, datos);

            return this.enCurso;
        },

        async enviar(metodo, datos) {
            const habia = this.sucio;
            let pudo = false;
            this.sucio = false;

            try {
                pudo = (await this.$wire[metodo](...datos)) === true;
            } catch {
                pudo = false;
            }

            this.guardando = false;
            this.fallo = !pudo;
            if (!pudo) this.sucio = this.sucio || habia;

            return pudo;
        },

        async salir(direccion) {
            if (!this.sucio || (await this.llamar('guardar'))) window.location.assign(direccion);
        },

        alSalirDeLaPagina(evento) {
            if (this.sucio) evento.preventDefault();
        },

        aplica(campo, valor) {
            const respuesta = this.$wire.respuestas[campo];

            return Array.isArray(respuesta) ? respuesta.includes(valor) : respuesta === valor;
        },
    }));
});
