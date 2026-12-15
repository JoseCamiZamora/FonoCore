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
    // Audiómetros y su calibración (HC-F3-03).
    case GestionarEquipos = 'equipos.gestionar';

    // Registro y agenda
    case VerPacientes = 'pacientes.ver';
    case GestionarPacientes = 'pacientes.gestionar';
    case GestionarEmpresas = 'empresas.gestionar';
    case GestionarOrdenes = 'ordenes.gestionar';
    case VerAgenda = 'agenda.ver';
    case GestionarAgenda = 'agenda.gestionar';
    // Ver la agenda de cualquier profesional; sin él, cada una ve solo la suya (HC-F2-02).
    case VerTodasLasAgendas = 'agenda.ver_todas';
    // Publicar las horas en que atiende (cada profesional, las suyas; HC-F2-01).
    case GestionarDisponibilidad = 'disponibilidad.gestionar';

    // Historia clínica (contenido clínico reservado)
    case VerHistoriaClinica = 'hc.ver';
    case DiligenciarHistoriaClinica = 'hc.diligenciar';

    // Portal de empresa
    case DescargarCertificadosPropios = 'portal.certificados';
}
