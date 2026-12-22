# Manual corto de FonoCore

Guía de uso por rol. Describe las pantallas tal como quedaron el 22 de diciembre de 2026; se actualiza en F6 después de
la capacitación con la profesional.

> Mientras falten los datos de la profesional (`docs/datos-profesional.md`), las plantillas, los cortes clínicos y los
> textos legales son de prueba: las historias y los certificados salen marcados «Sin validez».

## Para todos

- **Ingreso:** correo y contraseña. Nadie se registra solo: el Super admin crea el usuario con su contraseña y se la
  entrega. Si se olvida, el Super admin le pone una nueva (o «¿Olvidó su contraseña?» envía un enlace al correo).
- **Menú de la cuenta** (abajo a la izquierda): Ajustes (nombre y contraseña; el correo solo lo cambia el Super admin),
  modo oscuro o claro y Cerrar sesión. La
  aplicación abre en modo claro; cada persona elige el suyo.
- **Si algo sale mal:** al guardar con errores la pantalla sube al primero. Si sale de un formulario con cambios sin
  guardar, FonoCore pregunta antes. Si la sesión venció, pide volver a ingresar; lo ya guardado no se pierde.
- Un usuario puede tener varios roles (por ejemplo, Doctora y Super admin) y ve lo de todos. El de Empresa va solo.
- Si el Super admin desactiva un usuario, pierde la sesión en ese momento y no vuelve a entrar.
- **Buscar un paciente** (Registrador y Doctora): la barra de arriba busca en cualquier pantalla por nombre (con o sin
  tildes, desde 3 letras) o por cédula (con o sin puntos, desde 5 números). La tecla «/» la activa, Enter abre el
  primero y «Ver todos» lleva a Pacientes.
- **Perfil del paciente:** al abrirlo se ve su foto, sus datos principales y avisos (firma, exámenes sin cita), con
  pestañas: Historial (todo lo que ha pasado, lo más reciente primero, y lo pendiente por agendar), Órdenes,
  Historias clínicas, Documentos y Datos del paciente (donde se editan). El resultado de cada historia, sus PDF y las
  notas aclaratorias solo los ve la Doctora; el Registrador ve que la historia se cerró.

## Registrador

Registra pacientes, empresas, órdenes y firmas, y agenda las citas. No abre la historia clínica.

1. **Buscar antes de crear.** En Inicio escriba el documento en «¿Llegó un paciente?», o use «Registrar paciente»:
   FonoCore busca primero (con o sin puntos) y, si ya existe, abre su ficha. Así no hay pacientes repetidos.
2. **Registrar al paciente.** La foto es obligatoria: «Cámara» la toma con la cámara del equipo; también se puede
   subir un archivo. La edad se calcula sola. Elija su empresa actual (o «Crear empresa» si no está) o márquelo como
   Independiente. Si no sabe la EPS, elija «No recuerda»; los docentes del Estado van en «Magisterio».
3. **Firma.** Al guardar se pide la firma del paciente: marque que acepta los textos, firme en el recuadro con el pad o
   el mouse («Borrar firma» si salió mal) y «Registrar firma». Esa firma cubre sus órdenes siguientes; solo vuelve a
   firmar si cambia el texto. «Firmar después» deja la firma pendiente.
4. **Nueva orden.** Desde la ficha: elija los exámenes (Tamiz, Voz o ambos), el tipo de evaluación, el cargo y los
   datos laborales. La empresa convenio sale de la empresa actual del paciente; si trabaja en otra, marque «La empresa
   donde trabaja es otra». Si el paciente es menor o depende de alguien, marque «Requiere acompañante».
5. **Agendar.** En la orden, «Agendar» muestra solo las horas libres que publicó la profesional. Si en la semana no
   hay, pase a la siguiente con la flecha. Una cita lleva los exámenes marcados; el que desmarque queda para después.
6. **Cambiar o cancelar.** «Cambiar hora» mueve la cita. «Cancelar cita» pide el motivo y qué pasa con los exámenes:
   «Se harán otro día» (quedan Aplazados) o «Ya no se harán» (quedan Cancelados; no se deshace).
7. **Seguimiento.** Está en el menú, en «Consultas». Pendientes muestra lo que falta en los últimos 180 días (asignados,
   en proceso, incumplidos); desde cada renglón se agenda, se cambia la fecha o se marca «No se presentó», y el nombre
   lleva a la ficha.
   Buscar órdenes filtra por trabajador, número, empresa, examen, estado y fechas. Exámenes cerrados lista lo
   terminado, sin resultados, y se exporta a Excel; la doctora puede abrir la historia desde el renglón.
8. **Importar desde Excel.** «Importar desde Excel» descarga la plantilla, recibe el archivo y procesa en segundo
   plano. Las filas rechazadas se descargan con su motivo. Los importados quedan «incompletos» hasta tomarles la foto
   en la sede; a un registro incompleto no se le abre orden.

## Doctora (profesional)

Es la única que ve, diligencia y cierra la historia clínica. También puede registrar pacientes, crear sus órdenes y agendar (pasos 1 a 5 del Registrador).

1. **Publicar horas.** En Mi disponibilidad elija fecha (viene puesta la de hoy), desde, hasta y minutos por cita.
   «Repetir en otros días» publica las mismas horas todos los días marcados hasta la fecha que diga, incluida; para
   repetir solo los jueves, deje marcado solo el jueves. Al repetir, los festivos no se
   publican (salvo que marque «Publicar también los festivos») y se saltan los días que ya tienen horas que se cruzan;
   antes de publicar se dice cuáles. FonoCore no deja publicar dos espacios que se crucen. Se
   llega desde la Agenda, con «Publicar o editar mis horas», o con «Publicar horas» en un día sin horas (también en
   Inicio), con esa fecha ya puesta.
2. **Agendar desde la Agenda.** La Agenda muestra juntas las citas y las horas libres. Toque una hora libre, elija a quién
   (salen las órdenes que esperan cita) y confirme; al terminar vuelve a la Agenda.
3. **Citas pasadas por resolver.** Si una cita de otro día quedó sin atender, Inicio la muestra arriba: marque «No se
   presentó», cámbiele la fecha o véala en la Agenda.
4. **Atender.** En Inicio o en la Agenda aparecen sus citas. Desde el día de la cita, y con el consentimiento firmado,
   se abre la historia.
5. **Diligenciar.** La historia va por secciones (a la izquierda, con lo que falta en cada una). Se guarda sola cada
   cierto tiempo y al cambiar de sección; «Guardar ahora» guarda en el momento. Un dato inválido se marca en rojo y
   no se guarda, pero lo demás sí. «Siguiente» queda siempre a la vista, abajo.
   - Si el paciente ya tiene una historia cerrada del mismo examen, «Traer de esa historia» copia sus antecedentes y
     trabajos anteriores. Quedan en amarillo, «Por confirmar»: toque la respuesta para confirmarla o elija la otra si
     cambió. «Confirmar los negativos» los confirma juntos; cada positivo se confirma uno por uno. No se puede cerrar
     mientras falte alguno. «Quitar lo que falta confirmar» los deja otra vez sin responder.
   - En Antecedentes, marque primero los positivos y luego «Marcar los demás como Negativo».
   - En la otoscopia y en los órganos fonoarticulatorios, marque primero lo que no esté normal y luego «Marcar los demás
     como Normal». «Deshacer» los quita.
   - «Mis frases», junto a los campos de texto y al motivo de cada remisión, guarda lo que usted repite para insertarlo
     con un clic. Solo usted las ve; no escriba en ellas datos de un paciente.
   - En Audiometría, elija el audiómetro (avisa si la calibración venció) y escriba los umbrales: el audiograma y los
     cálculos se actualizan solos.
   - En el VHI-10, el puntaje se suma solo; «Aceptar las sugerencias» pone la interpretación que propone el sistema.
     Usted confirma o elige otra: el resultado de la evaluación siempre lo decide usted.
   - En Diagnóstico, busque la CIE-10 por código o palabra (sin tildes también); si hay equivalencia, se propone la
     CIE-11.
   - En Remisiones, cada remisión necesita su motivo. **El motivo nunca sale en el certificado de la empresa.** Las
     restricciones y las recomendaciones marcadas sí salen; «Otras recomendaciones u observaciones» queda solo en la
     historia.
6. **Guardar y seguir después.** Si faltan datos, deja la historia En proceso; se retoma desde Inicio con «Continuar».
7. **Cerrar.** En «Revisar y cerrar» se ve todo lo respondido. «Cerrar historia» pide confirmación: después **no se
   puede modificar**. Al cerrar se generan la historia en PDF (reservada: solo para el trabajador y el archivo) y el
   certificado para la empresa. Enseguida se muestra qué sigue: el otro examen de la misma cita, si tiene, y su próxima
   cita de hoy.
8. **Corregir una historia cerrada.** Solo con una nota aclaratoria (motivo y texto), que queda con su nombre, fecha y
   hora. Si la nota corrige lo que ve la empresa, marque «También corrige el certificado»: sale una versión nueva y la
   empresa ve solo esa.
9. **Cancelar una historia abierta.** «Cancelar historia» pide el motivo y es definitivo.

## Super admin

Administra la configuración. **No ve pacientes ni contenido clínico.** Todo está en `/admin`.

- **Usuarios:** «Nuevo usuario» con nombre, correo, roles y contraseña, que usted le entrega a la persona. En «Editar»
  se cambia el correo o se pone una contraseña nueva (vacía, no cambia). Un usuario de Empresa necesita su empresa. Los usuarios no se borran: se desactivan y se
  reactivan desde la pestaña Inactivos. Nadie puede desactivarse a sí mismo y siempre queda un Super admin activo.
- **Profesionales:** registro, especialidad y firma (imagen) de quien firma las historias.
- **Equipos:** audiómetros con su serie y fechas de calibración.
- **Empresas, Catálogos y Equivalencias CIE:** se crean, se editan y se desactivan; lo inactivo deja de salir en las
  listas, pero se sigue viendo donde ya se usó.
- **Auditoría:** quién hizo qué, cuándo, desde qué equipo e IP, con el antes y el después de cada campo. Lo clínico y
  los datos personales del paciente salen como «Reservado». Se filtra por fechas, persona, acción, tipo y número de
  orden, y se exporta a Excel. Si el archivo pasaría de 20.000 renglones, FonoCore pide acotar las fechas.

## Empresa

Ve solo los certificados de los exámenes que contrató su empresa. Nunca ve la historia clínica.

- **Buscar un trabajador:** escriba su documento completo y «Buscar». Aparecen sus certificados con «Descargar PDF».
  Si un certificado se corrigió, lo dice: reemplace el que tenía.
- **Descargar varios:** elija el periodo (hasta 3 meses) y el examen; «Solo los que no he descargado» trae los nuevos
  y los corregidos. Para descargar el ZIP se pide otra vez la contraseña.
- Cada descarga queda registrada.
