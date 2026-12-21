<?php

namespace App\Enums;

/**
 * Roles del sistema (CLAUDE.md §2.6). El valor es el nombre guardado en la tabla roles.
 * La matriz de permisos de cada rol vive aquí y la aplica RolesYPermisosSeeder.
 */
enum Rol: string
{
    case SuperAdmin = 'super_admin';
    case Registrador = 'registrador';
    case Profesional = 'profesional';
    case Empresa = 'empresa';

    public function etiqueta(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super admin',
            self::Registrador => 'Registrador',
            self::Profesional => 'Doctora (fonoaudióloga)',
            self::Empresa => 'Empresa',
        };
    }

    /**
     * Permisos del rol.
     *
     * - Super admin: solo lo administrativo (incluido el maestro de empresas y lo inactivo);
     *   NO ve contenido clínico de la HC (reserva de la HC).
     * - Registrador: registra paciente, empresa, orden y consentimiento, y agenda; NO abre la HC.
     * - Profesional: la única que ve, diligencia y cierra la HC. También registra pacientes y
     *   crea o edita empresas, publica su disponibilidad y puede agendar (decisiones del 10 dic 2026).
     * - Empresa: solo los certificados de sus propios trabajadores, buscando por cédula.
     *
     * @return list<Permiso>
     */
    public function permisos(): array
    {
        return match ($this) {
            self::SuperAdmin => [
                Permiso::GestionarUsuarios,
                Permiso::GestionarCatalogos,
                Permiso::VerAuditoria,
                Permiso::GestionarEmpresas,
                Permiso::GestionarInactivos,
                Permiso::GestionarProfesionales,
                Permiso::GestionarEquipos,
            ],
            self::Registrador => [
                Permiso::VerPacientes,
                Permiso::GestionarPacientes,
                Permiso::GestionarEmpresas,
                Permiso::GestionarOrdenes,
                Permiso::VerAgenda,
                Permiso::VerTodasLasAgendas,
                Permiso::GestionarAgenda,
            ],
            self::Profesional => [
                Permiso::VerPacientes,
                Permiso::GestionarPacientes,
                Permiso::GestionarEmpresas,
                Permiso::GestionarOrdenes,
                Permiso::VerAgenda,
                Permiso::GestionarAgenda,
                Permiso::GestionarDisponibilidad,
                Permiso::VerHistoriaClinica,
                Permiso::DiligenciarHistoriaClinica,
            ],
            self::Empresa => [
                Permiso::DescargarCertificadosPropios,
            ],
        };
    }
}
