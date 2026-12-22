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
    | Foto del paciente con la cámara (HC-F1-04). Si la cámara que da el navegador no abre (por ejemplo, una virtual
    | como la de OBS), prueba con las demás; si hay varias, deja elegir y recuerda la elección en este equipo.
    */
    window.Alpine.data('camaraFoto', () => ({
        stream: null,
        activa: false,
        abriendo: false,
        subiendo: false,
        error: '',
        camaras: [],
        camaraId: '',

        async encender(elegida = localStorage.getItem('fonocore.camara')) {
            if (this.abriendo) return;

            this.error = '';

            if (!navigator.mediaDevices?.getUserMedia) {
                this.error = 'La cámara solo funciona en localhost o en una dirección https. Suba un archivo.';
                return;
            }

            this.abriendo = true;
            this.apagar();

            try {
                const stream = await this.abrir(elegida);

                // Se salió de la pantalla mientras abría: no se deja la cámara encendida.
                if (!this.$refs.video?.isConnected) {
                    stream.getTracks().forEach((pista) => pista.stop());
                    return;
                }

                const pista = stream.getVideoTracks()[0];
                pista.addEventListener('ended', () => {
                    if (this.stream !== stream) return;
                    this.apagar();
                    this.error = 'La cámara se desconectó. Conéctela y pulse «Cámara» otra vez.';
                });

                this.stream = stream;
                this.$refs.video.srcObject = stream;
                this.activa = true;
                this.camaras = await this.listar();
                this.camaraId = pista.getSettings().deviceId ?? '';
            } catch (e) {
                this.error = this.explicar(e);
            } finally {
                this.abriendo = false;
            }
        },

        async abrir(elegida) {
            const pedir = (deviceId) =>
                navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 960 }, ...(deviceId ? { deviceId: { exact: deviceId } } : {}) },
                    audio: false,
                });

            let fallo = null;

            for (const id of elegida ? [elegida, null] : [null]) {
                try {
                    return await pedir(id);
                } catch (e) {
                    // Sin permiso no sirve insistir con otra cámara.
                    if (e.name === 'NotAllowedError') throw e;
                    fallo = e;
                }
            }

            for (const camara of await this.listar()) {
                try {
                    return await pedir(camara.deviceId);
                } catch (e) {
                    fallo = e;
                }
            }

            throw fallo;
        },

        async listar() {
            const equipos = await navigator.mediaDevices.enumerateDevices();

            return equipos
                .filter((equipo) => equipo.kind === 'videoinput' && equipo.deviceId !== '')
                .map(({ deviceId, label }, i) => ({ deviceId, nombre: label || `Cámara ${i + 1}` }));
        },

        async cambiar(deviceId) {
            localStorage.setItem('fonocore.camara', deviceId);
            await this.encender(deviceId);
        },

        explicar(e) {
            return (
                {
                    NotAllowedError: 'El navegador no tiene permiso para usar la cámara. Permítala en el icono junto a la dirección y vuelva a intentar.',
                    NotFoundError: 'No se encontró ninguna cámara. Revise que esté conectada y vuelva a intentar.',
                    NotReadableError: 'La cámara está conectada, pero no se pudo abrir. Cierre otros programas que la usen (Zoom, Teams, OBS) y vuelva a intentar.',
                }[e?.name] ?? 'No se pudo abrir la cámara. Vuelva a intentar o suba un archivo.'
            );
        },

        apagar() {
            const stream = this.stream;
            this.stream = null;
            this.activa = false;
            stream?.getTracks().forEach((pista) => pista.stop());
        },

        tomar() {
            const video = this.$refs.video;

            if (!video.videoWidth) {
                this.error = 'La cámara aún no muestra imagen. Espere un momento y vuelva a intentar.';
                return;
            }

            this.error = '';
            this.subiendo = true;

            const lienzo = document.createElement('canvas');
            lienzo.width = video.videoWidth;
            lienzo.height = video.videoHeight;
            lienzo.getContext('2d').drawImage(video, 0, 0);
            lienzo.toBlob(
                (imagen) => {
                    const fallar = () => {
                        this.subiendo = false;
                        this.error = 'No se pudo subir la foto. Intente de nuevo.';
                    };

                    if (!imagen) return fallar();

                    this.$wire.upload(
                        'foto',
                        new File([imagen], 'foto-camara.jpg', { type: 'image/jpeg' }),
                        () => {
                            this.subiendo = false;
                            this.apagar();
                        },
                        fallar,
                    );
                },
                'image/jpeg',
                0.92,
            );
        },

        destroy() {
            this.apagar();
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

        // Cambia de sección y muestra su inicio: sin esto la pantalla queda abajo, donde estaba «Siguiente». Desde
        // «Revisar y cerrar» lleva al dato que falta (F5-11); si no lo encuentra, también queda en el inicio.
        async irA(seccion, dato = null) {
            // Se toma antes de esperar: el botón de «Revisar y cerrar» desaparece al cambiar de sección, y Alpine busca
            // $root y $refs desde el elemento que se tocó.
            const raiz = this.$root;

            if (!(await this.llamar('irA', seccion))) return;

            await this.$nextTick();
            requestAnimationFrame(() => {
                if (dato !== null && this.mostrarDato(raiz, dato)) return;

                raiz.querySelector('[x-ref="titulo"]')?.focus({ preventScroll: true });
                window.scrollTo({ top: 0, behavior: 'instant' });
            });
        },

        // El dato lleva en data-dato la misma clave con que el servidor dice que falta («umbrales.derecho.250»). Si esa
        // clave no está en la pantalla (una fila que se quitó), sirve la del campo que la contiene.
        mostrarDato(raiz, dato) {
            const partes = dato.split('.');
            let destino = null;

            while (destino === null && partes.length > 0) {
                destino = raiz.querySelector(`[data-dato="${CSS.escape(partes.join('.'))}"]`);
                partes.pop();
            }

            if (destino === null) return false;

            const control = 'input, select, textarea, button';
            (destino.matches(control) ? destino : destino.querySelector(control))?.focus({ preventScroll: true });
            destino.scrollIntoView({ block: 'center', behavior: 'instant' });
            destino.animate(
                [
                    { outline: '3px solid #d97706', outlineOffset: '6px' },
                    { outline: '3px solid #d97706', outlineOffset: '6px', offset: 0.7 },
                    { outline: '3px solid transparent', outlineOffset: '6px' },
                ],
                { duration: 2500 },
            );

            return true;
        },

        // Tab en el último umbral de un oído pasa al primero del otro, sin recorrer los «Modo» (se llega con Mayús+Tab).
        saltarDeOido(evento) {
            const umbrales = (oido) => [...(oido?.querySelectorAll('input') ?? [])];
            const oido = evento.currentTarget;
            const primero = umbrales(oido.nextElementSibling)[0];

            if (evento.shiftKey || !primero || umbrales(oido).at(-1) !== evento.target) return;

            evento.preventDefault();
            primero.focus();
            primero.select();
        },

        // Tocar una respuesta traída la confirma, aunque sea la que ya estaba marcada (HC-F5-08). Espera a que el clic
        // termine: el valor llega a Livewire con el evento "change", que va después del "click".
        confirmar(clave) {
            setTimeout(() => this.llamar('confirmar', clave));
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

/*
| Sesión vencida durante una acción de Livewire (error 419): el aviso de Livewire sale en inglés. Se muestra en
| español y, si la persona acepta, se recarga la página, que la lleva a ingresar de nuevo.
*/
document.addEventListener('livewire:init', () => {
    let avisado = false;

    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status !== 419) {
                return;
            }

            preventDefault();

            if (avisado) {
                return;
            }

            avisado = true;

            if (window.confirm('Su sesión venció.\n¿Recargar la página para volver a ingresar? Lo que no alcanzó a guardar se pierde.')) {
                window.location.reload();
            }
        });
    });
});

/*
| Al guardar con errores, la pantalla sube al primero: en formularios largos el botón queda abajo y los
| mensajes arriba, y la persona creía que «no pasó nada». Solo tras una acción (guardar, cerrar...), no
| mientras escribe.
*/
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ component, commit, succeed }) => {
        if (! commit.calls || commit.calls.length === 0) {
            return;
        }

        succeed(() => {
            requestAnimationFrame(() => {
                const error = component.el.querySelector('[data-flux-error]:not(.hidden)');

                if (! error) {
                    return;
                }

                const caja = error.getBoundingClientRect();

                if (caja.top < 0 || caja.bottom > window.innerHeight) {
                    error.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });
        });
    });
});

/*
| Aviso al salir de un formulario largo con cambios sin guardar (paciente y orden). Uso: x-data="avisoSinGuardar"
| en la raíz del componente. Cubre cerrar o recargar la pestaña y los enlaces wire:navigate. Al guardar con éxito
| (Livewire redirige) no avisa; si el guardado falla, los cambios siguen pendientes.
*/
document.addEventListener('alpine:init', () => {
    window.Alpine.data('avisoSinGuardar', () => ({
        sucio: false,
        guardando: false,

        init() {
            const marcar = () => {
                this.sucio = true;
            };

            this.$el.addEventListener('input', marcar);
            this.$el.addEventListener('change', marcar);
            this.$el.addEventListener('submit', () => {
                this.guardando = true;
            });

            this.alCerrar = (evento) => {
                if (this.sucio && !this.guardando) evento.preventDefault();
            };
            this.alNavegar = (evento) => {
                if (!this.sucio || this.guardando) return;

                if (!window.confirm('Hay cambios sin guardar en este formulario. ¿Salir de todas formas y perderlos?')) {
                    evento.preventDefault();
                }
            };

            window.addEventListener('beforeunload', this.alCerrar);
            document.addEventListener('livewire:navigate', this.alNavegar);

            const id = this.$wire.$id;
            this.quitarGancho = window.Livewire.hook('commit', ({ component, succeed, fail }) => {
                if (component.id !== id) return;

                succeed(({ snapshot, effects }) => {
                    if (!this.guardando || effects?.redirect) return;

                    // Guardó sin salir de la pantalla: si no volvieron errores, ya no hay cambios pendientes.
                    const errores = JSON.parse(snapshot)?.memo?.errors ?? {};

                    if (Object.keys(errores).length === 0) this.sucio = false;
                    this.guardando = false;
                });
                fail(() => {
                    this.guardando = false;
                });
            });
        },

        destroy() {
            window.removeEventListener('beforeunload', this.alCerrar);
            document.removeEventListener('livewire:navigate', this.alNavegar);
            if (typeof this.quitarGancho === 'function') this.quitarGancho();
        },
    }));
});
