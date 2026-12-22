<?php
/**
 * Planes y bonos de sesiones (CPT terranima_plan).
 *
 * Se activan en la ficha del usuario, al guardar como Familia.
 * El título del CPT no enciende ningún servicio.
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Planes
{
    public const META_TIPO = 'tipo';
    public const META_ESTADO = 'estado';
    public const META_FAMILIA = 'familia_user_id';
    public const META_FECHA_INICIO = 'fecha_inicio';
    public const META_FECHA_FIN = 'fecha_fin';
    public const META_SESIONES_TOTAL = 'sesiones_total';
    public const META_SESIONES_USADAS = 'sesiones_usadas';
    public const META_SERVICIO = 'servicio';

    public const TIPO_PLAN = 'plan';
    public const TIPO_BONO = 'bono';
    public const ESTADO_ACTIVO = 'activo';
    public const ESTADO_AGOTADO = 'agotado';
    public const ESTADO_CADUCADO = 'caducado';
    public const ESTADO_INACTIVO = 'inactivo';

    public const SERVICIO_EDUCACION = 'educacion';
    public const SERVICIO_NUTRICION = 'nutricion';
    public const SERVICIO_GRUPAL = 'terapia_grupal';
    public const SERVICIO_BONO_NUTRICION = 'bono_nutricion';
    public const SERVICIO_BONO_DESARROLLO = 'bono_desarrollo';

    /** Por defecto hasta que el alta fije el pack de educación. */
    public const DEFAULT_SESIONES = 8;
    public const NUTRICION_PLAN = 4;
    public const TERAPIA_GRUPAL = 12;

    /**
     * @return int[]
     */
    public static function packs_educacion()
    {
        return array(8, 10, 12, 15);
    }

    /**
     * @param int $post_id
     * @return array<string, mixed>|null
     */
    public static function serialize($post_id)
    {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::PLAN) {
            return null;
        }

        $total = max(0, (int) get_post_meta($post_id, self::META_SESIONES_TOTAL, true));
        $usadas = max(0, (int) get_post_meta($post_id, self::META_SESIONES_USADAS, true));
        $servicio = (string) get_post_meta($post_id, self::META_SERVICIO, true);
        if ($total <= 0 && $servicio === '') {
            $total = self::DEFAULT_SESIONES;
        }
        $restantes = max(0, $total - $usadas);
        $inicio = (string) get_post_meta($post_id, self::META_FECHA_INICIO, true);
        $fin = (string) get_post_meta($post_id, self::META_FECHA_FIN, true);
        $hoy = current_time('Y-m-d');
        $guardado = (string) get_post_meta($post_id, self::META_ESTADO, true);
        $por_caducidad = self::es_servicio_plan($servicio);
        if ($guardado === self::ESTADO_INACTIVO) {
            $estado = self::ESTADO_INACTIVO;
            $restantes = 0;
        } elseif ($fin !== '' && $fin < $hoy) {
            $estado = self::ESTADO_CADUCADO;
            $restantes = 0;
        } elseif ($por_caducidad) {
            $estado = self::ESTADO_ACTIVO;
            $restantes = 1;
        } else {
            $estado = $restantes > 0 ? self::ESTADO_ACTIVO : self::ESTADO_AGOTADO;
        }

        if ($por_caducidad) {
            $pct = self::progreso_temporal($inicio, $fin, $hoy);
            $detalle = $fin !== ''
                ? sprintf(
                    /* translators: %s: end date */
                    __('Acceso hasta el %s', 'terranima-profile'),
                    date_i18n('j \d\e F \d\e Y', strtotime($fin . ' 12:00:00'))
                )
                : __('Plan de Acompañamiento activo', 'terranima-profile');
            $progreso_label = __('Tiempo del plan', 'terranima-profile');
        } else {
            $pct = $total > 0 ? (int) round(($usadas / $total) * 100) : 0;
            $detalle = sprintf(
                /* translators: 1: used sessions, 2: total sessions */
                __('Has usado %1$d de %2$d sesiones', 'terranima-profile'),
                min($usadas, $total),
                $total
            );
            $progreso_label = __('Sesiones usadas', 'terranima-profile');
        }

        return array(
            'id'                 => (string) $post_id,
            'titulo'             => $post->post_title,
            'subtitulo'          => self::subtitulo($servicio, $fin, $estado),
            'tipo'               => (string) get_post_meta($post_id, self::META_TIPO, true) ?: self::TIPO_BONO,
            'servicio'           => $servicio,
            'estado'             => $estado,
            'familiaUserId'      => (int) get_post_meta($post_id, self::META_FAMILIA, true),
            'fechaInicio'        => $inicio,
            'fechaFin'           => $fin,
            'sesionesTotal'      => $total,
            'sesionesUsadas'     => min($usadas, $total),
            'sesionesRestantes'  => $restantes,
            'accesoPorCaducidad' => $por_caducidad,
            'progresoPct'        => min(100, $pct),
            'progresoLabel'      => $progreso_label,
            'detalle'            => $detalle,
        );
    }

    /**
     * @param int $familia_id
     * @return array<int, array<string, mixed>>
     */
    public static function query_for_familia($familia_id)
    {
        $familia_id = (int) $familia_id;
        if ($familia_id <= 0) {
            return array();
        }

        self::consumir_dogcafe($familia_id);

        $q = new WP_Query(
            array(
                'post_type'      => Terranima_CPTs::PLAN,
                'post_status'    => 'publish',
                'posts_per_page' => 20,
                'orderby'        => 'date',
                'order'          => 'DESC',
                'meta_query'     => array(
                    array(
                        'key'   => self::META_FAMILIA,
                        'value' => $familia_id,
                        'type'  => 'NUMERIC',
                    ),
                ),
                'no_found_rows'  => true,
            )
        );

        $out = array();
        $hay_servicio = false;
        foreach ($q->posts as $post) {
            $item = self::serialize($post->ID);
            if (!$item || $item['estado'] === self::ESTADO_INACTIVO) {
                continue;
            }
            if ($item['servicio'] !== '') {
                $hay_servicio = true;
            }
            $out[] = $item;
        }

        if ($hay_servicio) {
            $filtrado = array();
            foreach ($out as $item) {
                if ($item['servicio'] !== '') {
                    $filtrado[] = $item;
                }
            }
            return $filtrado;
        }

        return $out;
    }

    /**
     * Crea el bono si la familia no tiene ninguno.
     *
     * @param int      $familia_id
     * @param int|null $sesiones_total Null = meta de alta o 8.
     * @return int|WP_Error plan post ID
     */
    public static function ensure_for_familia($familia_id, $sesiones_total = null)
    {
        $familia_id = (int) $familia_id;
        if ($familia_id <= 0) {
            return new WP_Error('terranima_plan_familia', __('Indica la familia del plan.', 'terranima-profile'), array('status' => 400));
        }

        $existing = self::active_plan_id($familia_id);
        if ($existing) {
            return $existing;
        }

        $total = $sesiones_total !== null ? (int) $sesiones_total : self::sesiones_contratadas($familia_id);
        if ($total <= 0) {
            $total = self::DEFAULT_SESIONES;
        }

        $usadas = 0;

        $post_id = wp_insert_post(
            array(
                'post_type'   => Terranima_CPTs::PLAN,
                'post_status' => 'publish',
                'post_title'  => __('Bono de sesiones', 'terranima-profile'),
                'post_author' => $familia_id,
            ),
            true
        );

        if (is_wp_error($post_id)) {
            return $post_id;
        }

        $hoy = current_time('Y-m-d');
        update_post_meta($post_id, self::META_TIPO, self::TIPO_BONO);
        update_post_meta($post_id, self::META_ESTADO, $usadas >= $total ? self::ESTADO_AGOTADO : self::ESTADO_ACTIVO);
        update_post_meta($post_id, self::META_FAMILIA, $familia_id);
        update_post_meta($post_id, self::META_FECHA_INICIO, $hoy);
        update_post_meta($post_id, self::META_SESIONES_TOTAL, $total);
        update_post_meta($post_id, self::META_SESIONES_USADAS, $usadas);

        return (int) $post_id;
    }

    /**
     * @param int $familia_id
     * @return int
     */
    public static function sesiones_contratadas($familia_id)
    {
        $meta = (int) get_user_meta($familia_id, Terranima_Roles::META_SESIONES_CONTRATADAS, true);
        return $meta > 0 ? $meta : self::DEFAULT_SESIONES;
    }

    /**
     * @param int $familia_id
     * @return int post ID or 0
     */
    public static function active_plan_id($familia_id)
    {
        $items = self::query_for_familia($familia_id);
        if (empty($items)) {
            return 0;
        }

        foreach ($items as $item) {
            if ((int) $item['sesionesRestantes'] > 0) {
                return (int) $item['id'];
            }
        }

        return (int) $items[0]['id'];
    }

    /**
     * Sesiones que todavía se pueden reservar de un servicio.
     * Nutrición usa el plan y, si ese cupo está a cero, el bono suelto.
     *
     * @param int    $familia_id
     * @param string $servicio
     * @return int
     */
    public static function restantes($familia_id, $servicio)
    {
        $plan_id = self::plan_para_consumir($familia_id, $servicio);
        if ($plan_id <= 0) {
            return 0;
        }
        $item = self::serialize($plan_id);
        return $item ? (int) $item['sesionesRestantes'] : 0;
    }

    /**
     * Suma de los servicios activos. No crea un bono si no hay ninguno.
     *
     * @param int $familia_id
     * @return int
     */
    public static function remaining($familia_id)
    {
        $suma = 0;
        foreach (self::query_for_familia($familia_id) as $item) {
            if ($item['estado'] === self::ESTADO_ACTIVO) {
                $suma += (int) $item['sesionesRestantes'];
            }
        }
        return $suma;
    }

    /**
     * @param string $tipo
     * @param string $especialidad
     * @return string Vacío si la cita no descuenta cupo (psicología individual).
     */
    public static function servicio_de_cita($tipo, $especialidad)
    {
        $tipo_cmp = function_exists('remove_accents') ? strtolower(remove_accents((string) $tipo)) : strtolower((string) $tipo);
        if ($tipo_cmp === 'dog cafe') {
            return self::SERVICIO_GRUPAL;
        }
        if ($tipo_cmp === 'grupo de desarrollo') {
            return self::SERVICIO_BONO_DESARROLLO;
        }
        if ($especialidad === 'nutricion' || $tipo_cmp === 'nutricion') {
            return self::SERVICIO_NUTRICION;
        }
        if ($especialidad === 'educacion_canina' || $tipo_cmp === 'educacion canina') {
            return self::SERVICIO_EDUCACION;
        }
        return '';
    }

    /**
     * @param int    $familia_id
     * @param string $servicio
     * @return int
     */
    public static function plan_para_consumir($familia_id, $servicio)
    {
        if ($servicio === self::SERVICIO_NUTRICION) {
            $plan = self::id_usable($familia_id, self::SERVICIO_NUTRICION);
            if ($plan > 0) {
                return $plan;
            }
            return self::id_usable($familia_id, self::SERVICIO_BONO_NUTRICION);
        }
        return self::id_usable($familia_id, $servicio);
    }

    /**
     * Resta una sesión del servicio de esa cita.
     *
     * @param int    $familia_id
     * @param int    $cita_id
     * @param string $tipo
     * @param string $especialidad
     * @return int|WP_Error plan ID, o 0 si no descuenta
     */
    public static function consume($familia_id, $cita_id, $tipo = '', $especialidad = '')
    {
        $cita_id = (int) $cita_id;
        $familia_id = (int) $familia_id;

        if ($cita_id > 0 && (int) get_post_meta($cita_id, Terranima_Citas::META_CUPO_CONSUMIDO, true) === 1) {
            return (int) get_post_meta($cita_id, Terranima_Citas::META_PLAN_ID, true);
        }

        if ($tipo === '' && $cita_id > 0) {
            $tipo = (string) get_post_meta($cita_id, Terranima_Citas::META_TIPO, true);
            $especialidad = (string) get_post_meta($cita_id, Terranima_Citas::META_ESPECIALIDAD, true);
        }

        $servicio = self::servicio_de_cita($tipo, $especialidad);
        if ($servicio === '') {
            return 0;
        }

        $plan_id = self::plan_para_consumir($familia_id, $servicio);
        if ($plan_id <= 0) {
            return new WP_Error('terranima_plan_agotado', self::mensaje_sin_cupo($servicio), array('status' => 409));
        }

        if (self::es_servicio_plan($servicio)) {
            self::increment_usadas_sin_tope($plan_id);
            update_post_meta($plan_id, self::META_ESTADO, self::ESTADO_ACTIVO);
        } else {
            $total = max(1, (int) get_post_meta($plan_id, self::META_SESIONES_TOTAL, true));
            $updated = self::increment_usadas($plan_id, $total);
            if (!$updated) {
                return new WP_Error('terranima_plan_agotado', self::mensaje_sin_cupo($servicio), array('status' => 409));
            }

            $usadas = (int) get_post_meta($plan_id, self::META_SESIONES_USADAS, true);
            update_post_meta($plan_id, self::META_ESTADO, $usadas >= $total ? self::ESTADO_AGOTADO : self::ESTADO_ACTIVO);
        }

        if ($cita_id > 0) {
            update_post_meta($cita_id, Terranima_Citas::META_PLAN_ID, $plan_id);
            update_post_meta($cita_id, Terranima_Citas::META_CUPO_CONSUMIDO, 1);
        }

        return $plan_id;
    }

    /**
     * Cada Dog Café ya celebrado descuenta una sesión de terapia de grupo.
     * Fuente: sesiones persistidas del grupo (no patrón). No-show también descuenta.
     *
     * @param int $familia_id
     */
    public static function consumir_dogcafe($familia_id)
    {
        if (!class_exists('Terranima_Dogcafe')) {
            return;
        }
        $familia_id = (int) $familia_id;
        $plan_id = self::find_id($familia_id, self::SERVICIO_GRUPAL);
        if ($plan_id <= 0 || !self::vigente($plan_id)) {
            return;
        }

        $grupo_id = Terranima_Dogcafe::grupo_id_de_familia($familia_id);
        if ($grupo_id === '' || !Terranima_Dogcafe::grupo($grupo_id)) {
            return;
        }

        $inicio = Terranima_Dogcafe::fecha_elegible_familia($familia_id);
        $hoy = current_time('Y-m-d');
        $fin = (string) get_post_meta($plan_id, self::META_FECHA_FIN, true);
        $hasta = ($fin !== '' && $fin < $hoy) ? $fin : $hoy;
        if ($inicio === '' || $inicio > $hasta) {
            return;
        }

        $ya = get_post_meta($plan_id, 'dogcafe_fechas', true);
        if (!is_array($ya)) {
            $ya = array();
        }

        foreach (Terranima_Dogcafe::fechas_sesiones_pasadas($grupo_id, $inicio, $hasta) as $fecha) {
            if (in_array($fecha, $ya, true)) {
                continue;
            }
            self::increment_usadas_sin_tope($plan_id);
            $ya[] = $fecha;
            update_post_meta($plan_id, 'dogcafe_fechas', $ya);
            update_post_meta($plan_id, self::META_ESTADO, self::ESTADO_ACTIVO);
        }
    }

    /**
     * @param int   $familia_id
     * @param array $config plan, educacion, bono_nutricion, bono_desarrollo
     */
    public static function sync_for_familia($familia_id, $config)
    {
        $familia_id = (int) $familia_id;
        if ($familia_id <= 0) {
            return;
        }

        $plan = !empty($config['plan']);
        $educacion = isset($config['educacion']) ? (int) $config['educacion'] : self::DEFAULT_SESIONES;
        if (!in_array($educacion, self::packs_educacion(), true)) {
            $educacion = self::DEFAULT_SESIONES;
        }
        $bono_nutricion = isset($config['bono_nutricion']) ? max(0, (int) $config['bono_nutricion']) : 0;
        $bono_desarrollo = isset($config['bono_desarrollo']) ? max(0, (int) $config['bono_desarrollo']) : 0;

        if ($plan) {
            self::upsert($familia_id, self::SERVICIO_EDUCACION, $educacion, true);
            self::upsert($familia_id, self::SERVICIO_NUTRICION, self::NUTRICION_PLAN, true);
            self::upsert($familia_id, self::SERVICIO_GRUPAL, self::TERAPIA_GRUPAL, true);
            update_user_meta($familia_id, Terranima_Roles::META_SESIONES_CONTRATADAS, $educacion);
        } else {
            self::desactivar($familia_id, self::SERVICIO_EDUCACION);
            self::desactivar($familia_id, self::SERVICIO_NUTRICION);
            self::desactivar($familia_id, self::SERVICIO_GRUPAL);
        }

        if ($bono_nutricion > 0) {
            self::upsert($familia_id, self::SERVICIO_BONO_NUTRICION, $bono_nutricion, false);
        } else {
            self::desactivar($familia_id, self::SERVICIO_BONO_NUTRICION);
        }
        if ($bono_desarrollo > 0) {
            self::upsert($familia_id, self::SERVICIO_BONO_DESARROLLO, $bono_desarrollo, false);
        } else {
            self::desactivar($familia_id, self::SERVICIO_BONO_DESARROLLO);
        }
    }

    /**
     * @param int $familia_id
     * @return array{plan: bool, educacion: int, bono_nutricion: int, bono_nutricion_on: bool, bono_desarrollo: int, bono_desarrollo_on: bool}
     */
    public static function config_de_familia($familia_id)
    {
        $edu_id = self::find_id($familia_id, self::SERVICIO_EDUCACION);
        $edu_total = $edu_id ? (int) get_post_meta($edu_id, self::META_SESIONES_TOTAL, true) : self::DEFAULT_SESIONES;
        if (!in_array($edu_total, self::packs_educacion(), true)) {
            $edu_total = self::DEFAULT_SESIONES;
        }
        $nutri_id = self::find_id($familia_id, self::SERVICIO_BONO_NUTRICION);
        $des_id = self::find_id($familia_id, self::SERVICIO_BONO_DESARROLLO);
        $nutri_total = $nutri_id ? (int) get_post_meta($nutri_id, self::META_SESIONES_TOTAL, true) : self::NUTRICION_PLAN;
        $des_total = $des_id ? (int) get_post_meta($des_id, self::META_SESIONES_TOTAL, true) : 6;

        return array(
            'plan'               => $edu_id > 0 && (string) get_post_meta($edu_id, self::META_ESTADO, true) !== self::ESTADO_INACTIVO,
            'educacion'          => $edu_total,
            'bono_nutricion'     => $nutri_total > 0 ? $nutri_total : self::NUTRICION_PLAN,
            'bono_nutricion_on'  => $nutri_id > 0 && (string) get_post_meta($nutri_id, self::META_ESTADO, true) !== self::ESTADO_INACTIVO,
            'bono_desarrollo'    => $des_total > 0 ? $des_total : 6,
            'bono_desarrollo_on' => $des_id > 0 && (string) get_post_meta($des_id, self::META_ESTADO, true) !== self::ESTADO_INACTIVO,
        );
    }

    /**
     * @param string $servicio
     * @return string
     */
    public static function mensaje_sin_cupo($servicio)
    {
        switch ($servicio) {
            case self::SERVICIO_EDUCACION:
                return __('El Plan de Acompañamiento no está activo.', 'terranima-profile');
            case self::SERVICIO_NUTRICION:
                return __('No hay plan ni bono de nutrición activo.', 'terranima-profile');
            case self::SERVICIO_BONO_DESARROLLO:
                return __('No quedan sesiones en el bono de grupos de desarrollo.', 'terranima-profile');
            case self::SERVICIO_GRUPAL:
                return __('El Plan de Acompañamiento no está activo.', 'terranima-profile');
            default:
                return __('No quedan sesiones para este servicio.', 'terranima-profile');
        }
    }

    /**
     * Devuelve la sesión si se cancela o rechaza una cita que ya descontó cupo.
     *
     * @param int $cita_id
     */
    public static function restore($cita_id)
    {
        $cita_id = (int) $cita_id;
        if ($cita_id <= 0) {
            return;
        }

        if ((int) get_post_meta($cita_id, Terranima_Citas::META_CUPO_CONSUMIDO, true) !== 1) {
            return;
        }

        $plan_id = (int) get_post_meta($cita_id, Terranima_Citas::META_PLAN_ID, true);
        if ($plan_id <= 0) {
            return;
        }

        self::decrement_usadas($plan_id);
        $item = self::serialize($plan_id);
        if ($item && (int) $item['sesionesRestantes'] > 0) {
            update_post_meta($plan_id, self::META_ESTADO, self::ESTADO_ACTIVO);
        }

        delete_post_meta($cita_id, Terranima_Citas::META_CUPO_CONSUMIDO);
    }

    /**
     * @param int $familia_id
     * @return int
     */
    public static function count_citas_que_consumen($familia_id)
    {
        $q = new WP_Query(
            array(
                'post_type'      => Terranima_CPTs::CITA,
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    'relation' => 'AND',
                    array(
                        'key'   => Terranima_Citas::META_FAMILIA_USER,
                        'value' => (int) $familia_id,
                        'type'  => 'NUMERIC',
                    ),
                    array(
                        'key'     => Terranima_Citas::META_ESTADO,
                        'value'   => array('pendiente', 'confirmada', 'completada'),
                        'compare' => 'IN',
                    ),
                ),
            )
        );

        return (int) $q->found_posts;
    }

    /**
     * @param string $servicio
     * @param string $fin
     * @param string $estado
     * @return string
     */
    private static function subtitulo($servicio, $fin, $estado)
    {
        if ($servicio === '') {
            return __('Sesiones con el equipo', 'terranima-profile');
        }
        if ($servicio === self::SERVICIO_BONO_NUTRICION || $servicio === self::SERVICIO_BONO_DESARROLLO) {
            return __('Bono suelto, aparte del plan', 'terranima-profile');
        }
        if ($fin === '') {
            return __('Plan de Acompañamiento', 'terranima-profile');
        }
        $fecha = date_i18n('j \d\e F \d\e Y', strtotime($fin . ' 12:00:00'));
        if ($estado === self::ESTADO_CADUCADO) {
            return sprintf(__('Caducó el %s', 'terranima-profile'), $fecha);
        }
        return sprintf(__('Vigente hasta el %s', 'terranima-profile'), $fecha);
    }

    /**
     * @param int    $familia_id
     * @param string $servicio
     * @return int
     */
    public static function find_id($familia_id, $servicio)
    {
        $q = new WP_Query(
            array(
                'post_type'      => Terranima_CPTs::PLAN,
                'post_status'    => 'publish',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_query'     => array(
                    array(
                        'key'   => self::META_FAMILIA,
                        'value' => (int) $familia_id,
                        'type'  => 'NUMERIC',
                    ),
                    array(
                        'key'   => self::META_SERVICIO,
                        'value' => $servicio,
                    ),
                ),
            )
        );
        return empty($q->posts) ? 0 : (int) $q->posts[0];
    }

    /**
     * @param int $plan_id
     * @return bool
     */
    public static function vigente($plan_id)
    {
        if ((string) get_post_meta($plan_id, self::META_ESTADO, true) === self::ESTADO_INACTIVO) {
            return false;
        }
        $fin = (string) get_post_meta($plan_id, self::META_FECHA_FIN, true);
        return $fin === '' || $fin >= current_time('Y-m-d');
    }

    /**
     * @param int    $familia_id
     * @param string $servicio
     * @return int
     */
    private static function id_usable($familia_id, $servicio)
    {
        $plan_id = self::find_id($familia_id, $servicio);
        if ($plan_id <= 0 || !self::vigente($plan_id)) {
            return 0;
        }
        if (self::es_servicio_plan($servicio)) {
            return $plan_id;
        }
        $total = (int) get_post_meta($plan_id, self::META_SESIONES_TOTAL, true);
        $usadas = (int) get_post_meta($plan_id, self::META_SESIONES_USADAS, true);
        return $usadas < $total ? $plan_id : 0;
    }

    /**
     * Educación, nutrición y Dog Café del plan se rigen por la fecha de fin, no por un cupo visible.
     *
     * @param string $servicio
     * @return bool
     */
    public static function es_servicio_plan($servicio)
    {
        return in_array(
            $servicio,
            array(self::SERVICIO_EDUCACION, self::SERVICIO_NUTRICION, self::SERVICIO_GRUPAL),
            true
        );
    }

    /**
     * @param string $inicio
     * @param string $fin
     * @param string $hoy
     * @return int
     */
    private static function progreso_temporal($inicio, $fin, $hoy)
    {
        if ($inicio === '' || $fin === '') {
            return 0;
        }
        $t0 = strtotime($inicio . ' 12:00:00');
        $t1 = strtotime($fin . ' 12:00:00');
        $tn = strtotime($hoy . ' 12:00:00');
        if (!$t0 || !$t1 || $t1 <= $t0) {
            return 0;
        }
        $pct = (int) round((($tn - $t0) / ($t1 - $t0)) * 100);
        return max(0, min(100, $pct));
    }

    /**
     * @param int    $familia_id
     * @param string $servicio
     * @param int    $total
     * @param bool   $caduca
     * @return int
     */
    private static function upsert($familia_id, $servicio, $total, $caduca)
    {
        $total = max(1, (int) $total);
        $plan_id = self::find_id($familia_id, $servicio);
        $hoy = current_time('Y-m-d');
        if ($plan_id <= 0) {
            $plan_id = wp_insert_post(
                array(
                    'post_type'   => Terranima_CPTs::PLAN,
                    'post_status' => 'publish',
                    'post_title'  => self::titulo($servicio),
                    'post_author' => $familia_id,
                ),
                true
            );
            if (is_wp_error($plan_id) || !$plan_id) {
                return 0;
            }
            $plan_id = (int) $plan_id;
            $fin = $caduca ? self::sumar_meses($hoy, 12) : '';
            update_post_meta($plan_id, self::META_TIPO, $caduca ? self::TIPO_PLAN : self::TIPO_BONO);
            update_post_meta($plan_id, self::META_SERVICIO, $servicio);
            update_post_meta($plan_id, self::META_FAMILIA, $familia_id);
            update_post_meta($plan_id, self::META_FECHA_INICIO, $hoy);
            update_post_meta($plan_id, self::META_FECHA_FIN, $fin);
            update_post_meta($plan_id, self::META_SESIONES_USADAS, 0);
        }

        $usadas = (int) get_post_meta($plan_id, self::META_SESIONES_USADAS, true);
        if ($total < $usadas) {
            $total = $usadas;
        }
        update_post_meta($plan_id, self::META_SESIONES_TOTAL, $total);
        wp_update_post(
            array(
                'ID'         => $plan_id,
                'post_title' => self::titulo($servicio),
            )
        );

        $fin = (string) get_post_meta($plan_id, self::META_FECHA_FIN, true);
        if ($caduca && $fin === '') {
            $inicio = (string) get_post_meta($plan_id, self::META_FECHA_INICIO, true);
            $fin = self::sumar_meses($inicio !== '' ? $inicio : $hoy, 12);
            update_post_meta($plan_id, self::META_FECHA_FIN, $fin);
        }
        if ($fin !== '' && $fin < $hoy) {
            $estado = self::ESTADO_CADUCADO;
        } elseif ($caduca) {
            $estado = self::ESTADO_ACTIVO;
        } else {
            $estado = $usadas >= $total ? self::ESTADO_AGOTADO : self::ESTADO_ACTIVO;
        }
        update_post_meta($plan_id, self::META_ESTADO, $estado);
        update_post_meta($plan_id, self::META_TIPO, $caduca ? self::TIPO_PLAN : self::TIPO_BONO);
        return $plan_id;
    }

    /**
     * @param int    $familia_id
     * @param string $servicio
     */
    private static function desactivar($familia_id, $servicio)
    {
        $plan_id = self::find_id($familia_id, $servicio);
        if ($plan_id > 0) {
            update_post_meta($plan_id, self::META_ESTADO, self::ESTADO_INACTIVO);
        }
    }

    /**
     * @param string $servicio
     * @return string
     */
    private static function titulo($servicio)
    {
        switch ($servicio) {
            case self::SERVICIO_EDUCACION:
                return __('Plan de Acompañamiento · Educación canina', 'terranima-profile');
            case self::SERVICIO_NUTRICION:
                return __('Plan de Acompañamiento · Nutrición', 'terranima-profile');
            case self::SERVICIO_GRUPAL:
                return __('Plan de Acompañamiento · Dog Café (terapia de grupo)', 'terranima-profile');
            case self::SERVICIO_BONO_NUTRICION:
                return __('Bono de nutrición', 'terranima-profile');
            case self::SERVICIO_BONO_DESARROLLO:
                return __('Bono de grupos de desarrollo', 'terranima-profile');
            default:
                return __('Bono de sesiones', 'terranima-profile');
        }
    }

    /**
     * @param string $fecha
     * @param int    $meses
     * @return string
     */
    private static function sumar_meses($fecha, $meses)
    {
        $dt = date_create_immutable($fecha . ' 12:00:00', wp_timezone());
        if (!$dt) {
            return $fecha;
        }
        $next = $dt->modify('+' . (int) $meses . ' months');
        return $next ? $next->format('Y-m-d') : $fecha;
    }

    /**
     * @param int $plan_id
     * @param int $total
     * @return bool
     */
    private static function increment_usadas($plan_id, $total)
    {
        global $wpdb;

        $affected = $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->postmeta} SET meta_value = meta_value + 1
                WHERE post_id = %d AND meta_key = %s AND CAST(meta_value AS UNSIGNED) < %d",
                $plan_id,
                self::META_SESIONES_USADAS,
                $total
            )
        );

        clean_post_cache($plan_id);
        wp_cache_delete($plan_id, 'post_meta');

        return $affected === 1;
    }

    /**
     * Suma uso interno del plan sin bloquear por un tope de sesiones.
     *
     * @param int $plan_id
     */
    private static function increment_usadas_sin_tope($plan_id)
    {
        $usadas = max(0, (int) get_post_meta($plan_id, self::META_SESIONES_USADAS, true));
        update_post_meta($plan_id, self::META_SESIONES_USADAS, $usadas + 1);
    }

    /**
     * @param int $plan_id
     */
    private static function decrement_usadas($plan_id)
    {
        global $wpdb;

        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$wpdb->postmeta} SET meta_value = meta_value - 1
                WHERE post_id = %d AND meta_key = %s AND CAST(meta_value AS UNSIGNED) > 0",
                $plan_id,
                self::META_SESIONES_USADAS
            )
        );

        clean_post_cache($plan_id);
        wp_cache_delete($plan_id, 'post_meta');
    }
}
