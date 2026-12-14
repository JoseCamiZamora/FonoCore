<?php

namespace App\Enums;

/**
 * Permisos del sistema. El valor es el nombre guardado en la tabla permissions.
 * Se comprueban con Policies o con el middleware "permission:<valor>"; nunca con el nombre del rol.
 */
enum Permiso: string
{
    // Administración
    case GestionarUsuarios = 'usuarios.gestionar';
    case GestionarCatalogos = 'catalogos.gestionar';
    case VerAuditoria = 'auditoria.ver';
    // Ver lo inactivo, desactivar y reactivar (empresas, catálogos, usuarios, profesionales). Plan §4.3.
    case GestionarInactivos = 'inactivos.gestionar';
    // Datos profesionales que firman la HC: registro, especialidad y firma (HC-F1-03).
    case GestionarProfesionales = 'profesionales.gestionar';

    // Registro y agenda
    case VerPacientes = 'pacientes.ver';
    case GestionarPacientes = 'pacientes.gestionar';
    case GestionarEmpresas = 'empresas.gestionar';
    case GestionarOrdenes = 'ordenes.gestionar';
    case VerAgenda = 'agenda.ver';
    case GestionarAgenda = 'agenda.gestionar';
    // Publicar las horas en que atiende (cada profesional, las suyas; HC-F2-01).
    case GestionarDisponibilidad = 'disponibilidad.gestionar';

    // Historia clínica (contenido clínico reservado)
    case VerHistoriaClinica = 'hc.ver';
    case DiligenciarHistoriaClinica = 'hc.diligenciar';

    // Portal de empresa
    case DescargarCertificadosPropios = 'portal.certificados';
}
