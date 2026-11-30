<?php
/**
 * Dog Café: grupos con un día fijo al mes. La familia no lo pide.
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Dogcafe
{
    public const OPTION = 'terranima_dogcafe_grupos';
    public const META_GRUPO = 'terranima_dogcafe_grupo';
    public const META_DESDE = 'terranima_dogcafe_desde';

    /**
     * @return array<int, string>
     */
    public static function ordinales()
    {
        return array(
            1 => 'primer',
            2 => 'segundo',
            3 => 'tercer',
            4 => 'cuarto',
        );
    }

    /**
     * @return array<int, string>
     */
    public static function dias()
    {
        return array(
            1 => 'lunes',
            2 => 'martes',
            3 => 'miércoles',
            4 => 'jueves',
            5 => 'viernes',
            6 => 'sábado',
            7 => 'domingo',
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function grupos()
    {
        $raw = get_option(self::OPTION, array());
        if (!is_array($raw)) {
            return array();
        }
        $out = array();
        foreach ($raw as $row) {
            $clean = self::sanitize_grupo(is_array($row) ? $row : array());
            if ($clean) {
                $out[] = $clean;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|WP_Error
     */
    public static function guardar($data)
    {
        $clean = self::sanitize_grupo($data);
        if (!$clean) {
            return new WP_Error('terranima_dogcafe_invalid', __('Indica nombre, semana del mes, día y hora.', 'terranima-profile'), array('status' => 400));
        }
        if ($clean['id'] === '') {
            $clean['id'] = 'g' . substr(md5(uniqid('', true)), 0, 8);
        }

        $grupos = self::grupos();
        $found = false;
        foreach ($grupos as $i => $grupo) {
            if ($grupo['id'] === $clean['id']) {
                $grupos[$i] = $clean;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $grupos[] = $clean;
        }
        update_option(self::OPTION, $grupos, false);
        return $clean;
    }

    /**
     * @param string $id
     * @return true|WP_Error
     */
    public static function borrar($id)
    {
        $id = sanitize_key($id);
        $grupos = self::grupos();
        $next = array();
        $existed = false;
        foreach ($grupos as $grupo) {
            if ($grupo['id'] === $id) {
                $existed = true;
                continue;
            }
            $next[] = $grupo;
        }
        if (!$existed) {
            return new WP_Error('terranima_dogcafe_missing', __('Ese grupo no existe.', 'terranima-profile'), array('status' => 404));
        }
        update_option(self::OPTION, $next, false);

        $users = get_users(
            array(
                'meta_key'   => self::META_GRUPO,
                'meta_value' => $id,
                'fields'     => 'ID',
                'number'     => 500,
            )
        );
        foreach ($users as $user_id) {
            delete_user_meta((int) $user_id, self::META_GRUPO);
        }
        return true;
    }

    /**
     * @param int    $familia_id
     * @param string $grupo_id Vacío quita el grupo.
     */
    public static function asignar_familia($familia_id, $grupo_id)
    {
        $familia_id = (int) $familia_id;
        $grupo_id = sanitize_key((string) $grupo_id);
        if ($familia_id <= 0) {
            return;
        }
        $actual = self::grupo_id_de_familia($familia_id);
        if ($grupo_id === '' || !self::grupo($grupo_id)) {
            delete_user_meta($familia_id, self::META_GRUPO);
            return;
        }
        if ($actual === $grupo_id) {
            return;
        }
        update_user_meta($familia_id, self::META_GRUPO, $grupo_id);
        update_user_meta($familia_id, self::META_DESDE, current_time('Y-m-d'));
    }

    /**
     * @param string $id
     * @return array<string, mixed>|null
     */
    public static function grupo($id)
    {
        $id = sanitize_key($id);
        foreach (self::grupos() as $grupo) {
            if ($grupo['id'] === $id) {
                return $grupo;
            }
        }
        return null;
    }

    /**
     * @param int $familia_id
     * @return string
     */
    public static function grupo_id_de_familia($familia_id)
    {
        return sanitize_key((string) get_user_meta((int) $familia_id, self::META_GRUPO, true));
    }

    /**
     * @param string $grupo_id
     * @return array<int, int>
     */
    public static function familia_ids_del_grupo($grupo_id)
    {
        $grupo_id = sanitize_key($grupo_id);
        if ($grupo_id === '') {
            return array();
        }
        $users = get_users(
            array(
                'role'       => Terranima_Roles::ROLE_FAMILIA,
                'meta_key'   => self::META_GRUPO,
                'meta_value' => $grupo_id,
                'fields'     => 'ID',
                'number'     => 500,
            )
        );
        $ids = array();
        foreach ($users as $id) {
            $ids[] = (int) $id;
        }
        return $ids;
    }

    /**
     * @param int $year
     * @param int $month
     * @param int $ordinal 1-4
     * @param int $weekday 1-7 (lunes-domingo)
     * @return string|null Y-m-d
     */
    public static function fecha_en_mes($year, $month, $ordinal, $weekday)
    {
        $tz = wp_timezone();
        $first = date_create_immutable(sprintf('%04d-%02d-01 12:00:00', $year, $month), $tz);
        if (!$first) {
            return null;
        }
        $first_dow = (int) $first->format('N');
        $delta = ($weekday - $first_dow + 7) % 7;
        $day = 1 + $delta + (($ordinal - 1) * 7);
        if ($day > (int) $first->format('t')) {
            return null;
        }
        return $first->setDate($year, $month, $day)->format('Y-m-d');
    }

    /**
     * Próximas fechas del grupo, hasta 12 meses (la duración del plan).
     *
     * @param array<string, mixed> $grupo
     * @return string[]
     */
    public static function proximas_fechas($grupo)
    {
        $tz = wp_timezone();
        $hoy_dt = date_create_immutable(current_time('Y-m-d') . ' 12:00:00', $tz);
        if (!$hoy_dt) {
            return array();
        }
        $limite = $hoy_dt->modify('+12 months');
        $hoy = $hoy_dt->format('Y-m-d');
        $fin = $limite ? $limite->format('Y-m-d') : $hoy;
        $cursor = $hoy_dt->modify('first day of this month');
        $fechas = array();
        while ($cursor && $cursor->format('Y-m-d') <= $fin) {
            $fecha = self::fecha_en_mes(
                (int) $cursor->format('Y'),
                (int) $cursor->format('n'),
                (int) $grupo['ordinal'],
                (int) $grupo['weekday']
            );
            if ($fecha && $fecha >= $hoy && $fecha <= $fin) {
                $fechas[] = $fecha;
            }
            $cursor = $cursor->modify('+1 month');
        }
        return $fechas;
    }

    /**
     * @param WP_User $user
     * @return array<int, array<string, mixed>>
     */
    public static function citas_para_usuario($user)
    {
        if (!$user instanceof WP_User) {
            return array();
        }
        $tipo = Terranima_Auth::get_tipo($user);
        if ($tipo === Terranima_Roles::TIPO_FAMILIA) {
            $grupo = self::grupo(self::grupo_id_de_familia((int) $user->ID));
            if (!$grupo) {
                return array();
            }
            return self::citas_de_familia((int) $user->ID, $grupo);
        }
        if ($tipo !== Terranima_Roles::TIPO_PROFESIONAL) {
            return array();
        }

        $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
        $es_educador = in_array(Terranima_Roles::ROLE_EDUCADOR, (array) $user->roles, true);
        if ($esp === 'psicologia') {
            $out = array();
            foreach (self::grupos() as $grupo) {
                $out = array_merge($out, self::citas_del_grupo($grupo));
            }
            return $out;
        }
        if (!$es_educador) {
            return array();
        }

        $out = array();
        foreach (Terranima_Asignaciones::familia_ids_for_profesional($user) as $familia_id) {
            $grupo = self::grupo(self::grupo_id_de_familia((int) $familia_id));
            if (!$grupo) {
                continue;
            }
            $out = array_merge($out, self::citas_de_familia((int) $familia_id, $grupo));
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private static function sanitize_grupo($data)
    {
        $ordinales = self::ordinales();
        $dias = self::dias();
        $ordinal = isset($data['ordinal']) ? (int) $data['ordinal'] : 0;
        $weekday = isset($data['weekday']) ? (int) $data['weekday'] : 0;
        $nombre = isset($data['nombre']) ? sanitize_text_field((string) $data['nombre']) : '';
        $hora = isset($data['hora']) ? sanitize_text_field((string) $data['hora']) : '';
        if (!isset($ordinales[$ordinal]) || !isset($dias[$weekday]) || $nombre === '' || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
            return null;
        }
        $grupo = array(
            'id'       => isset($data['id']) ? sanitize_key((string) $data['id']) : '',
            'nombre'   => $nombre,
            'ordinal'  => $ordinal,
            'weekday'  => $weekday,
            'hora'     => $hora,
            'etiqueta' => sprintf('%s %s de cada mes · %s', ucfirst($ordinales[$ordinal]), $dias[$weekday], $hora),
        );
        return $grupo;
    }

    /**
     * @param int                  $familia_id
     * @param array<string, mixed> $grupo
     * @return array<int, array<string, mixed>>
     */
    private static function citas_de_familia($familia_id, $grupo)
    {
        $user = get_userdata($familia_id);
        if (!$user) {
            return array();
        }
        if (class_exists('Terranima_Planes')) {
            Terranima_Planes::consumir_dogcafe($familia_id);
        }
        $familia_nombre = (string) get_user_meta($familia_id, Terranima_Roles::META_NOMBRE_FAMILIA, true);
        if ($familia_nombre === '') {
            $familia_nombre = Terranima_Auth::get_display_name($user);
        }
        $out = array();
        foreach (self::proximas_fechas($grupo) as $fecha) {
            $out[] = self::cita_base($grupo, $fecha, array(
                'animal'         => $grupo['nombre'],
                'familia'        => $familia_nombre,
                'tutor'          => Terranima_Auth::get_display_name($user),
                'familiaUserId'  => $familia_id,
                'direccion'      => (string) get_user_meta($familia_id, Terranima_Roles::META_DIRECCION, true),
                'notas'          => $grupo['etiqueta'],
            ));
        }
        return $out;
    }

    /**
     * Una fila por fecha, con las familias del grupo. No se duplica por persona.
     *
     * @param array<string, mixed> $grupo
     * @return array<int, array<string, mixed>>
     */
    private static function citas_del_grupo($grupo)
    {
        $nombres = array();
        foreach (self::familia_ids_del_grupo($grupo['id']) as $familia_id) {
            if (class_exists('Terranima_Planes')) {
                Terranima_Planes::consumir_dogcafe((int) $familia_id);
            }
            $nombre = (string) get_user_meta($familia_id, Terranima_Roles::META_NOMBRE_FAMILIA, true);
            if ($nombre === '') {
                $user = get_userdata($familia_id);
                $nombre = $user ? Terranima_Auth::get_display_name($user) : '';
            }
            if ($nombre !== '') {
                $nombres[] = $nombre;
            }
        }
        $notas = $nombres
            ? sprintf('Familias: %s. %s', implode(', ', $nombres), $grupo['etiqueta'])
            : sprintf('Sin familias asignadas. %s', $grupo['etiqueta']);
        $cuantas = count($nombres);
        if ($cuantas === 0) {
            $resumen = 'Sin familias';
        } elseif ($cuantas === 1) {
            $resumen = '1 familia';
        } else {
            $resumen = $cuantas . ' familias';
        }

        $out = array();
        foreach (self::proximas_fechas($grupo) as $fecha) {
            $out[] = self::cita_base($grupo, $fecha, array(
                'animal'        => $resumen,
                'familia'       => $grupo['nombre'],
                'tutor'         => '',
                'familiaUserId' => null,
                'direccion'     => '',
                'notas'         => $notas,
            ));
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $grupo
     * @param string               $fecha
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function cita_base($grupo, $fecha, $extra)
    {
        return array_merge(
            array(
                'id'              => 'dogcafe-' . $grupo['id'] . '-' . $fecha,
                'fecha'           => $fecha,
                'hora'            => $grupo['hora'],
                'tipo'            => 'Dog café',
                'profesional'     => 'Psicología',
                'especialidad'    => 'psicologia',
                'estado'          => 'confirmada',
                'soloProfesional' => true,
                'fija'            => true,
                'fechaPropuesta'  => null,
                'horaPropuesta'   => null,
            ),
            $extra
        );
    }
}
