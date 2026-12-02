<?php
/**
 * Dog Café: grupos A–J y sesiones programadas (no patrón automático).
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Dogcafe
{
    public const OPTION = 'terranima_dogcafe_grupos';
    public const OPTION_SCHEMA = 'terranima_dogcafe_schema';
    public const META_GRUPO = 'terranima_dogcafe_grupo';
    public const META_DESDE = 'terranima_dogcafe_desde';
    public const META_SESION_GRUPO = 'grupo_id';
    public const META_SESION_FECHA = 'fecha';
    public const META_SESION_HORA = 'hora';
    public const META_SESION_ESTADO = 'estado';
    public const META_RECORDATORIO = 'recordatorio_enviado';
    public const MAX_FAMILIAS = 15;
    public const ESTADO_PROGRAMADA = 'programada';
    public const ESTADO_CANCELADA = 'cancelada';
    public const SCHEMA_VERSION = 2;

    /**
     * @return string[] ids a…j
     */
    public static function letras()
    {
        return array('a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j');
    }

    /**
     * Migra grupos A–J y materializa patrones legacy una sola vez.
     */
    public static function maybe_upgrade()
    {
        $ver = (int) get_option(self::OPTION_SCHEMA, 0);
        if ($ver >= self::SCHEMA_VERSION) {
            self::ensure_grupos_aj();
            return;
        }

        $legacy = get_option(self::OPTION, array());
        if (!is_array($legacy)) {
            $legacy = array();
        }

        self::ensure_grupos_aj();
        self::materializar_patrones_legacy($legacy);
        update_option(self::OPTION_SCHEMA, self::SCHEMA_VERSION, false);
    }

    /**
     * Garantiza grupos A–J. Conserva notas/nombres custom si el id ya existe.
     */
    public static function ensure_grupos_aj()
    {
        $actual = get_option(self::OPTION, array());
        if (!is_array($actual)) {
            $actual = array();
        }

        $by_id = array();
        foreach ($actual as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = isset($row['id']) ? sanitize_key((string) $row['id']) : '';
            if ($id !== '') {
                $by_id[$id] = $row;
            }
        }

        // Mapear grupos legacy con id tipo gxxxxxxxx a la primera letra libre.
        $libres = self::letras();
        foreach ($by_id as $id => $row) {
            if (in_array($id, self::letras(), true)) {
                continue;
            }
            $letra = array_shift($libres);
            if ($letra === null) {
                break;
            }
            while (isset($by_id[$letra]) && !empty($libres)) {
                $letra = array_shift($libres);
            }
            if ($letra === null || isset($by_id[$letra])) {
                break;
            }
            $nombre_legacy = isset($row['nombre']) ? sanitize_text_field((string) $row['nombre']) : '';
            $by_id[$letra] = array(
                'id'     => $letra,
                'nombre' => $nombre_legacy !== '' ? $nombre_legacy : ('Grupo ' . strtoupper($letra)),
                'nota'   => self::nota_from_legacy($row),
            );
            // Reasignar familias del id legacy.
            $users = get_users(
                array(
                    'meta_key'   => self::META_GRUPO,
                    'meta_value' => $id,
                    'fields'     => 'ID',
                    'number'     => 500,
                )
            );
            foreach ($users as $uid) {
                update_user_meta((int) $uid, self::META_GRUPO, $letra);
            }
            unset($by_id[$id]);
        }

        $out = array();
        foreach (self::letras() as $letra) {
            if (isset($by_id[$letra])) {
                $clean = self::sanitize_grupo($by_id[$letra]);
                if ($clean) {
                    $out[] = $clean;
                    continue;
                }
            }
            $out[] = array(
                'id'       => $letra,
                'nombre'   => 'Grupo ' . strtoupper($letra),
                'nota'     => '',
                'etiqueta' => 'Grupo ' . strtoupper($letra),
            );
        }
        update_option(self::OPTION, $out, false);
    }

    /**
     * @param array<int, mixed> $legacy
     */
    private static function materializar_patrones_legacy($legacy)
    {
        foreach ($legacy as $row) {
            if (!is_array($row)) {
                continue;
            }
            $ordinal = isset($row['ordinal']) ? (int) $row['ordinal'] : 0;
            $weekday = isset($row['weekday']) ? (int) $row['weekday'] : 0;
            $hora = isset($row['hora']) ? sanitize_text_field((string) $row['hora']) : '';
            $old_id = isset($row['id']) ? sanitize_key((string) $row['id']) : '';
            if ($ordinal < 1 || $weekday < 1 || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
                continue;
            }
            $grupo_id = in_array($old_id, self::letras(), true) ? $old_id : '';
            if ($grupo_id === '') {
                // Buscar por nombre mapeado en ensure.
                $nombre = isset($row['nombre']) ? sanitize_text_field((string) $row['nombre']) : '';
                foreach (self::grupos() as $g) {
                    if ($nombre !== '' && $g['nombre'] === $nombre) {
                        $grupo_id = $g['id'];
                        break;
                    }
                }
            }
            if ($grupo_id === '' || !self::grupo($grupo_id)) {
                continue;
            }

            $pseudo = array(
                'id'      => $grupo_id,
                'ordinal' => $ordinal,
                'weekday' => $weekday,
                'hora'    => $hora,
            );
            foreach (self::proximas_fechas_legacy($pseudo) as $fecha) {
                if (self::sesion_en_fecha($grupo_id, $fecha)) {
                    continue;
                }
                self::crear_sesion(
                    array(
                        'grupo_id' => $grupo_id,
                        'fecha'    => $fecha,
                        'hora'     => $hora,
                    )
                );
            }
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return string
     */
    private static function nota_from_legacy($row)
    {
        $ordinales = array(1 => 'primer', 2 => 'segundo', 3 => 'tercer', 4 => 'cuarto');
        $dias = array(
            1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves',
            5 => 'viernes', 6 => 'sábado', 7 => 'domingo',
        );
        $ordinal = isset($row['ordinal']) ? (int) $row['ordinal'] : 0;
        $weekday = isset($row['weekday']) ? (int) $row['weekday'] : 0;
        $hora = isset($row['hora']) ? sanitize_text_field((string) $row['hora']) : '';
        if (!isset($ordinales[$ordinal]) || !isset($dias[$weekday]) || $hora === '') {
            return isset($row['nota']) ? sanitize_text_field((string) $row['nota']) : '';
        }
        return sprintf('%s %s de cada mes · %s', ucfirst($ordinales[$ordinal]), $dias[$weekday], $hora);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function grupos()
    {
        $raw = get_option(self::OPTION, array());
        if (!is_array($raw) || empty($raw)) {
            self::ensure_grupos_aj();
            $raw = get_option(self::OPTION, array());
        }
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
     * Grupos con ocupación y familias (para listados).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function grupos_con_ocupacion()
    {
        $out = array();
        foreach (self::grupos() as $grupo) {
            $familias = array();
            foreach (self::familia_ids_del_grupo($grupo['id']) as $fid) {
                $user = get_userdata($fid);
                $nombre = (string) get_user_meta($fid, Terranima_Roles::META_NOMBRE_FAMILIA, true);
                if ($nombre === '' && $user) {
                    $nombre = Terranima_Auth::get_display_name($user);
                }
                $familias[] = array(
                    'id'     => $fid,
                    'nombre' => $nombre,
                );
            }
            $n = count($familias);
            $grupo['familias'] = $familias;
            $grupo['ocupacion'] = $n;
            $grupo['ocupacionLabel'] = $n . '/' . self::MAX_FAMILIAS;
            $grupo['lleno'] = $n >= self::MAX_FAMILIAS;
            $out[] = $grupo;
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
            return new WP_Error(
                'terranima_dogcafe_invalid',
                __('Indica un grupo válido (A–J) y un nombre.', 'terranima-profile'),
                array('status' => 400)
            );
        }
        if ($clean['id'] === '' || !in_array($clean['id'], self::letras(), true)) {
            return new WP_Error(
                'terranima_dogcafe_invalid',
                __('Solo se admiten grupos A–J.', 'terranima-profile'),
                array('status' => 400)
            );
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
     * No se borran grupos A–J; se vacían asignaciones.
     *
     * @param string $id
     * @return true|WP_Error
     */
    public static function borrar($id)
    {
        $id = sanitize_key($id);
        if (!self::grupo($id)) {
            return new WP_Error('terranima_dogcafe_missing', __('Ese grupo no existe.', 'terranima-profile'), array('status' => 404));
        }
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
            delete_user_meta((int) $user_id, self::META_DESDE);
        }
        return true;
    }

    /**
     * @param int    $familia_id
     * @param string $grupo_id Vacío quita el grupo.
     * @return true|WP_Error
     */
    public static function asignar_familia($familia_id, $grupo_id)
    {
        $familia_id = (int) $familia_id;
        $grupo_id = sanitize_key((string) $grupo_id);
        if ($familia_id <= 0) {
            return new WP_Error('terranima_dogcafe_familia', __('Familia no válida.', 'terranima-profile'), array('status' => 400));
        }
        $actual = self::grupo_id_de_familia($familia_id);
        if ($grupo_id === '') {
            delete_user_meta($familia_id, self::META_GRUPO);
            return true;
        }
        if (!self::grupo($grupo_id)) {
            return new WP_Error('terranima_dogcafe_missing', __('Ese grupo no existe.', 'terranima-profile'), array('status' => 404));
        }
        if ($actual === $grupo_id) {
            return true;
        }
        $ocupacion = count(self::familia_ids_del_grupo($grupo_id));
        if ($ocupacion >= self::MAX_FAMILIAS) {
            return new WP_Error(
                'terranima_dogcafe_lleno',
                __('Este grupo ya tiene 15 familias.', 'terranima-profile'),
                array('status' => 400)
            );
        }
        update_user_meta($familia_id, self::META_GRUPO, $grupo_id);
        update_user_meta($familia_id, self::META_DESDE, current_time('Y-m-d'));
        return true;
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
     * Fecha desde la que la familia es elegible para Dog Café.
     *
     * @param int $familia_id
     * @return string Y-m-d o ''
     */
    public static function fecha_elegible_familia($familia_id)
    {
        $familia_id = (int) $familia_id;
        $desde = (string) get_user_meta($familia_id, self::META_DESDE, true);
        $inicio = '';
        if (class_exists('Terranima_Planes')) {
            $plan_id = Terranima_Planes::find_id($familia_id, Terranima_Planes::SERVICIO_GRUPAL);
            if ($plan_id > 0) {
                $inicio = (string) get_post_meta($plan_id, Terranima_Planes::META_FECHA_INICIO, true);
            }
        }
        if ($inicio === '' && $desde === '') {
            return '';
        }
        if ($inicio === '') {
            return $desde;
        }
        if ($desde === '') {
            return $inicio;
        }
        return $desde > $inicio ? $desde : $inicio;
    }

    /**
     * @param int $familia_id
     * @return bool
     */
    public static function familia_tiene_plan_grupal($familia_id)
    {
        if (!class_exists('Terranima_Planes')) {
            return false;
        }
        $plan_id = Terranima_Planes::find_id((int) $familia_id, Terranima_Planes::SERVICIO_GRUPAL);
        return $plan_id > 0 && Terranima_Planes::vigente($plan_id);
    }

    // —— Sesiones persistidas ——

    /**
     * @param string $grupo_id '' = todas
     * @param bool   $incluir_canceladas
     * @return array<int, array<string, mixed>>
     */
    public static function sesiones($grupo_id = '', $incluir_canceladas = false)
    {
        $meta_query = array();
        if ($grupo_id !== '') {
            $meta_query[] = array(
                'key'   => self::META_SESION_GRUPO,
                'value' => sanitize_key($grupo_id),
            );
        }
        if (!$incluir_canceladas) {
            $meta_query[] = array(
                'key'     => self::META_SESION_ESTADO,
                'value'   => self::ESTADO_CANCELADA,
                'compare' => '!=',
            );
        }

        $posts = get_posts(
            array(
                'post_type'      => Terranima_CPTs::DOGCAFE_SESION,
                'post_status'    => 'publish',
                'posts_per_page' => 500,
                'orderby'        => 'meta_value',
                'meta_key'       => self::META_SESION_FECHA,
                'order'          => 'ASC',
                'meta_query'     => $meta_query ? $meta_query : array(),
            )
        );

        $out = array();
        foreach ($posts as $post) {
            $row = self::serialize_sesion((int) $post->ID);
            if ($row) {
                $out[] = $row;
            }
        }
        return $out;
    }

    /**
     * @param int $id
     * @return array<string, mixed>|null
     */
    public static function serialize_sesion($id)
    {
        $id = (int) $id;
        $post = get_post($id);
        if (!$post || $post->post_type !== Terranima_CPTs::DOGCAFE_SESION) {
            return null;
        }
        $grupo_id = sanitize_key((string) get_post_meta($id, self::META_SESION_GRUPO, true));
        $grupo = self::grupo($grupo_id);
        return array(
            'id'           => $id,
            'grupoId'      => $grupo_id,
            'grupoNombre'  => $grupo ? $grupo['nombre'] : $grupo_id,
            'fecha'        => (string) get_post_meta($id, self::META_SESION_FECHA, true),
            'hora'         => (string) get_post_meta($id, self::META_SESION_HORA, true),
            'estado'       => (string) get_post_meta($id, self::META_SESION_ESTADO, true) ?: self::ESTADO_PROGRAMADA,
            'recordatorio' => (string) get_post_meta($id, self::META_RECORDATORIO, true) === '1',
        );
    }

    /**
     * @param string $grupo_id
     * @param string $fecha
     * @return int 0 si no hay
     */
    public static function sesion_en_fecha($grupo_id, $fecha)
    {
        $posts = get_posts(
            array(
                'post_type'      => Terranima_CPTs::DOGCAFE_SESION,
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array('key' => self::META_SESION_GRUPO, 'value' => sanitize_key($grupo_id)),
                    array('key' => self::META_SESION_FECHA, 'value' => $fecha),
                    array(
                        'key'     => self::META_SESION_ESTADO,
                        'value'   => self::ESTADO_CANCELADA,
                        'compare' => '!=',
                    ),
                ),
            )
        );
        return $posts ? (int) $posts[0] : 0;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|WP_Error
     */
    public static function crear_sesion($data)
    {
        $grupo_id = isset($data['grupo_id']) ? sanitize_key((string) $data['grupo_id']) : '';
        $fecha = isset($data['fecha']) ? sanitize_text_field((string) $data['fecha']) : '';
        $hora = isset($data['hora']) ? sanitize_text_field((string) $data['hora']) : '';
        if (!self::grupo($grupo_id)) {
            return new WP_Error('terranima_dogcafe_missing', __('Indica un grupo válido.', 'terranima-profile'), array('status' => 400));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
            return new WP_Error('terranima_dogcafe_fecha', __('Indica fecha y hora válidas.', 'terranima-profile'), array('status' => 400));
        }
        $existente = self::sesion_en_fecha($grupo_id, $fecha);
        if ($existente > 0) {
            return new WP_Error(
                'terranima_dogcafe_dup',
                __('Ya hay una sesión de Dog Café ese día para este grupo.', 'terranima-profile'),
                array('status' => 400)
            );
        }

        $grupo = self::grupo($grupo_id);
        $title = sprintf('Dog Café · %s · %s %s', $grupo['nombre'], $fecha, $hora);
        $id = wp_insert_post(
            array(
                'post_type'   => Terranima_CPTs::DOGCAFE_SESION,
                'post_status' => 'publish',
                'post_title'  => $title,
            ),
            true
        );
        if (is_wp_error($id)) {
            return $id;
        }
        update_post_meta($id, self::META_SESION_GRUPO, $grupo_id);
        update_post_meta($id, self::META_SESION_FECHA, $fecha);
        update_post_meta($id, self::META_SESION_HORA, $hora);
        update_post_meta($id, self::META_SESION_ESTADO, self::ESTADO_PROGRAMADA);
        return self::serialize_sesion((int) $id);
    }

    /**
     * @param int                  $id
     * @param array<string, mixed> $data
     * @return array<string, mixed>|WP_Error
     */
    public static function actualizar_sesion($id, $data)
    {
        $id = (int) $id;
        $actual = self::serialize_sesion($id);
        if (!$actual) {
            return new WP_Error('terranima_dogcafe_sesion', __('Sesión no encontrada.', 'terranima-profile'), array('status' => 404));
        }

        $fecha = isset($data['fecha']) ? sanitize_text_field((string) $data['fecha']) : $actual['fecha'];
        $hora = isset($data['hora']) ? sanitize_text_field((string) $data['hora']) : $actual['hora'];
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
            return new WP_Error('terranima_dogcafe_fecha', __('Indica fecha y hora válidas.', 'terranima-profile'), array('status' => 400));
        }

        // Reprogramar: no dejar el mes vacío — la nueva fecha debe existir (es el mismo post).
        $dup = self::sesion_en_fecha($actual['grupoId'], $fecha);
        if ($dup > 0 && $dup !== $id) {
            return new WP_Error(
                'terranima_dogcafe_dup',
                __('Ya hay una sesión ese día para este grupo.', 'terranima-profile'),
                array('status' => 400)
            );
        }

        update_post_meta($id, self::META_SESION_FECHA, $fecha);
        update_post_meta($id, self::META_SESION_HORA, $hora);
        update_post_meta($id, self::META_SESION_ESTADO, self::ESTADO_PROGRAMADA);
        if ($fecha !== $actual['fecha']) {
            delete_post_meta($id, self::META_RECORDATORIO);
        }
        $grupo = self::grupo($actual['grupoId']);
        $nombre = $grupo ? $grupo['nombre'] : $actual['grupoId'];
        wp_update_post(
            array(
                'ID'         => $id,
                'post_title' => sprintf('Dog Café · %s · %s %s', $nombre, $fecha, $hora),
            )
        );
        return self::serialize_sesion($id);
    }

    /**
     * No permite borrar sin sustituto: exige nueva fecha/hora (reprogramar).
     *
     * @param int                  $id
     * @param array<string, mixed> $data debe incluir fecha y hora nuevas
     * @return array<string, mixed>|WP_Error
     */
    public static function reprogramar_sesion($id, $data)
    {
        if (empty($data['fecha']) || empty($data['hora'])) {
            return new WP_Error(
                'terranima_dogcafe_reprogramar',
                __('Para quitar una fecha hay que indicar el día y hora de sustitución del mismo mes.', 'terranima-profile'),
                array('status' => 400)
            );
        }
        $actual = self::serialize_sesion((int) $id);
        if (!$actual) {
            return new WP_Error('terranima_dogcafe_sesion', __('Sesión no encontrada.', 'terranima-profile'), array('status' => 404));
        }
        $nueva = sanitize_text_field((string) $data['fecha']);
        if (substr($nueva, 0, 7) !== substr($actual['fecha'], 0, 7)) {
            return new WP_Error(
                'terranima_dogcafe_mes',
                __('La sesión sustituta debe ser del mismo mes.', 'terranima-profile'),
                array('status' => 400)
            );
        }
        return self::actualizar_sesion((int) $id, $data);
    }

    /**
     * Genera N sesiones mensuales a partir de una fecha/hora base.
     *
     * @param string $grupo_id
     * @param string $fecha_inicio
     * @param string $hora
     * @param int    $cantidad
     * @return array<int, array<string, mixed>>|WP_Error
     */
    public static function generar_serie($grupo_id, $fecha_inicio, $hora, $cantidad = 12)
    {
        $cantidad = max(1, min(24, (int) $cantidad));
        if (!self::grupo($grupo_id)) {
            return new WP_Error('terranima_dogcafe_missing', __('Indica un grupo válido.', 'terranima-profile'), array('status' => 400));
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_inicio) || !preg_match('/^\d{2}:\d{2}$/', $hora)) {
            return new WP_Error('terranima_dogcafe_fecha', __('Indica fecha y hora válidas.', 'terranima-profile'), array('status' => 400));
        }
        $tz = wp_timezone();
        $cursor = date_create_immutable($fecha_inicio . ' 12:00:00', $tz);
        if (!$cursor) {
            return new WP_Error('terranima_dogcafe_fecha', __('Fecha no válida.', 'terranima-profile'), array('status' => 400));
        }
        $creadas = array();
        for ($i = 0; $i < $cantidad; $i++) {
            $fecha = $cursor->format('Y-m-d');
            if (!self::sesion_en_fecha($grupo_id, $fecha)) {
                $sesion = self::crear_sesion(
                    array(
                        'grupo_id' => $grupo_id,
                        'fecha'    => $fecha,
                        'hora'     => $hora,
                    )
                );
                if (!is_wp_error($sesion)) {
                    $creadas[] = $sesion;
                }
            }
            $cursor = $cursor->modify('+1 month');
            if (!$cursor) {
                break;
            }
        }
        return $creadas;
    }

    /**
     * Fechas de sesiones pasadas del grupo (para cupos).
     *
     * @param string $grupo_id
     * @param string $desde Y-m-d
     * @param string $hasta Y-m-d
     * @return string[]
     */
    public static function fechas_sesiones_pasadas($grupo_id, $desde, $hasta)
    {
        $fechas = array();
        foreach (self::sesiones($grupo_id, false) as $sesion) {
            $f = $sesion['fecha'];
            if ($f >= $desde && $f <= $hasta) {
                $fechas[] = $f;
            }
        }
        sort($fechas);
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
        $vistos = array();
        foreach (Terranima_Asignaciones::familia_ids_for_profesional($user) as $familia_id) {
            $grupo = self::grupo(self::grupo_id_de_familia((int) $familia_id));
            if (!$grupo) {
                continue;
            }
            foreach (self::citas_de_familia((int) $familia_id, $grupo) as $cita) {
                $key = $cita['id'] . '-' . $familia_id;
                if (isset($vistos[$key])) {
                    continue;
                }
                $vistos[$key] = true;
                $out[] = $cita;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>|null
     */
    private static function sanitize_grupo($data)
    {
        $id = isset($data['id']) ? sanitize_key((string) $data['id']) : '';
        $nombre = isset($data['nombre']) ? sanitize_text_field((string) $data['nombre']) : '';
        $nota = isset($data['nota']) ? sanitize_text_field((string) $data['nota']) : '';
        if ($nombre === '' && $id !== '' && in_array($id, self::letras(), true)) {
            $nombre = 'Grupo ' . strtoupper($id);
        }
        if ($nombre === '') {
            return null;
        }
        // Legacy: si solo vienen ordinal/weekday, convertir a nota.
        if ($nota === '' && isset($data['ordinal'], $data['weekday'])) {
            $nota = self::nota_from_legacy($data);
        }
        if ($id === '') {
            // Intentar derivar de «Grupo A».
            if (preg_match('/\b([A-Ja-j])\b/', $nombre, $m)) {
                $id = strtolower($m[1]);
            }
        }
        if ($id === '' || !in_array($id, self::letras(), true)) {
            return null;
        }
        return array(
            'id'       => $id,
            'nombre'   => $nombre,
            'nota'     => $nota,
            'etiqueta' => $nota !== '' ? ($nombre . ' · ' . $nota) : $nombre,
        );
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
        $elegible = self::fecha_elegible_familia($familia_id);
        $fin_plan = '';
        if (class_exists('Terranima_Planes')) {
            $plan_id = Terranima_Planes::find_id($familia_id, Terranima_Planes::SERVICIO_GRUPAL);
            if ($plan_id > 0) {
                $fin_plan = (string) get_post_meta($plan_id, Terranima_Planes::META_FECHA_FIN, true);
            }
        }

        $out = array();
        foreach (self::sesiones($grupo['id'], false) as $sesion) {
            if ($elegible !== '' && $sesion['fecha'] < $elegible) {
                continue;
            }
            if ($fin_plan !== '' && $sesion['fecha'] > $fin_plan) {
                continue;
            }
            $out[] = self::cita_from_sesion(
                $sesion,
                $grupo,
                array(
                    'animal'        => $grupo['nombre'],
                    'familia'       => $familia_nombre,
                    'tutor'         => Terranima_Auth::get_display_name($user),
                    'familiaUserId' => $familia_id,
                    'direccion'     => (string) get_user_meta($familia_id, Terranima_Roles::META_DIRECCION, true),
                    'notas'         => $grupo['etiqueta'],
                )
            );
        }
        return $out;
    }

    /**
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
        foreach (self::sesiones($grupo['id'], false) as $sesion) {
            $out[] = self::cita_from_sesion(
                $sesion,
                $grupo,
                array(
                    'animal'        => $resumen,
                    'familia'       => $grupo['nombre'],
                    'tutor'         => '',
                    'familiaUserId' => null,
                    'direccion'     => '',
                    'notas'         => $notas,
                )
            );
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $sesion
     * @param array<string, mixed> $grupo
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function cita_from_sesion($sesion, $grupo, $extra)
    {
        $hoy = current_time('Y-m-d');
        $pasada = $sesion['fecha'] < $hoy;
        return array_merge(
            array(
                'id'              => (string) $sesion['id'],
                'fecha'           => $sesion['fecha'],
                'hora'            => $sesion['hora'],
                'tipo'            => 'Dog café',
                'profesional'     => 'Psicología',
                'especialidad'    => 'psicologia',
                'estado'          => $pasada ? 'completada' : 'confirmada',
                'soloProfesional' => true,
                'fija'            => true,
                'dogcafeSesionId' => (int) $sesion['id'],
                'dogcafeGrupoId'  => $grupo['id'],
                'fechaPropuesta'  => null,
                'horaPropuesta'   => null,
            ),
            $extra
        );
    }

    /**
     * Legacy: calcular próximas fechas por patrón (solo migración).
     *
     * @param array<string, mixed> $grupo
     * @return string[]
     */
    public static function proximas_fechas_legacy($grupo)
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
     * @param int $year
     * @param int $month
     * @param int $ordinal
     * @param int $weekday
     * @return string|null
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
     * Cron: recordatorios 3 días antes.
     */
    public static function cron_recordatorios()
    {
        if (self::mail_silencio()) {
            return;
        }
        $tz = wp_timezone();
        $objetivo = date_create_immutable(current_time('Y-m-d') . ' 12:00:00', $tz);
        if (!$objetivo) {
            return;
        }
        $objetivo = $objetivo->modify('+3 days')->format('Y-m-d');

        foreach (self::sesiones('', false) as $sesion) {
            if ($sesion['fecha'] !== $objetivo || !empty($sesion['recordatorio'])) {
                continue;
            }
            $enviados = 0;
            foreach (self::familia_ids_del_grupo($sesion['grupoId']) as $fid) {
                $elegible = self::fecha_elegible_familia($fid);
                if ($elegible !== '' && $sesion['fecha'] < $elegible) {
                    continue;
                }
                if (!self::familia_tiene_plan_grupal($fid) && $elegible === '') {
                    // Sin plan ni desde: no avisar.
                    continue;
                }
                $user = get_userdata($fid);
                if (!$user || !is_email($user->user_email)) {
                    continue;
                }
                $cuando = self::formato_cuando($sesion['fecha'], $sesion['hora']);
                $asunto = sprintf(
                    /* translators: %s: datetime */
                    __('Recordatorio Dog Café · %s', 'terranima-profile'),
                    $cuando
                );
                $cuerpo = implode(
                    "\n",
                    array(
                        __('Hola,', 'terranima-profile'),
                        '',
                        __('Te recordamos que tienes una sesión de Dog Café (terapia de grupo) en 3 días.', 'terranima-profile'),
                        $cuando,
                        sprintf(__('Grupo: %s', 'terranima-profile'), $sesion['grupoNombre']),
                        '',
                        __('Si no puedes asistir, coméntalo con tu educador. Esta sesión forma parte de tu plan.', 'terranima-profile'),
                        home_url('/profile'),
                    )
                );
                wp_mail($user->user_email, $asunto, $cuerpo);
                $enviados++;
            }
            update_post_meta((int) $sesion['id'], self::META_RECORDATORIO, '1');
            unset($enviados);
        }
    }

    /**
     * @param string $fecha
     * @param string $hora
     * @return string
     */
    private static function formato_cuando($fecha, $hora)
    {
        $ts = strtotime($fecha . ' ' . $hora);
        if (!$ts) {
            return $fecha . ' ' . $hora;
        }
        return date_i18n('l j F Y · H:i', $ts) . ' h';
    }

    /**
     * @return bool
     */
    private static function mail_silencio()
    {
        if (defined('WP_CLI') && WP_CLI) {
            return true;
        }
        return (bool) apply_filters('terranima_cita_mail_silencio', false);
    }

    public static function schedule_cron()
    {
        if (!wp_next_scheduled('terranima_dogcafe_recordatorios')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'terranima_dogcafe_recordatorios');
        }
    }

    public static function clear_cron()
    {
        $ts = wp_next_scheduled('terranima_dogcafe_recordatorios');
        while ($ts) {
            wp_unschedule_event($ts, 'terranima_dogcafe_recordatorios');
            $ts = wp_next_scheduled('terranima_dogcafe_recordatorios');
        }
    }
}
