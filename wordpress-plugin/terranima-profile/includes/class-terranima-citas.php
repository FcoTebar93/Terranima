<?php
/**
 * Servicio de citas (CPT terranima_cita).
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Citas
{
    public const META_FECHA = 'fecha';
    public const META_HORA = 'hora';
    public const META_ESTADO = 'estado';
    public const META_ESPECIALIDAD = 'especialidad';
    public const META_TIPO = 'tipo_cita';
    public const META_FAMILIA_USER = 'familia_user_id';
    public const META_PROFESIONAL_USER = 'profesional_user_id';
    public const META_ANIMAL_NOMBRE = 'animal_nombre';
    public const META_SOLO_PROFESIONAL = 'solo_profesional';
    public const META_PLAN_ID = 'plan_id';
    public const META_CUPO_CONSUMIDO = 'cupo_consumido';
    /** Día que propone la familia, sin sustituir la cita hasta que el profesional lo acepte. */
    public const META_FECHA_PROPUESTA = 'fecha_propuesta';
    public const META_HORA_PROPUESTA = 'hora_propuesta';

    public const ESTADOS = array('pendiente', 'confirmada', 'rechazada', 'cancelada', 'completada');

    /**
     * @param string $label_or_slug
     * @return string slug
     */
    public static function especialidad_slug($label_or_slug)
    {
        $label_or_slug = trim((string) $label_or_slug);
        $map = Terranima_Roles::especialidades();
        if (isset($map[$label_or_slug])) {
            return $label_or_slug;
        }
        foreach ($map as $slug => $label) {
            if (strcasecmp($label, $label_or_slug) === 0) {
                return $slug;
            }
        }
        return sanitize_title($label_or_slug);
    }

    /**
     * @param string $slug
     * @return string
     */
    public static function especialidad_label($slug)
    {
        $map = Terranima_Roles::especialidades();
        return isset($map[$slug]) ? $map[$slug] : $slug;
    }

    /**
     * @param int $post_id
     * @return array<string, mixed>|null
     */
    public static function serialize($post_id)
    {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::CITA) {
            return null;
        }

        $familia_id = (int) get_post_meta($post_id, self::META_FAMILIA_USER, true);
        $familia_user = $familia_id ? get_user_by('id', $familia_id) : null;
        $especialidad = (string) get_post_meta($post_id, self::META_ESPECIALIDAD, true);
        $tipo = (string) get_post_meta($post_id, self::META_TIPO, true);
        if ($tipo === '') {
            $tipo = self::especialidad_label($especialidad);
        }

        $familia_nombre = $familia_user
            ? (string) get_user_meta($familia_id, Terranima_Roles::META_NOMBRE_FAMILIA, true)
            : '';
        if ($familia_nombre === '' && $familia_user) {
            $familia_nombre = Terranima_Auth::get_display_name($familia_user);
        }

        return array(
            'id'              => (string) $post_id,
            'fecha'           => (string) get_post_meta($post_id, self::META_FECHA, true),
            'hora'            => (string) get_post_meta($post_id, self::META_HORA, true),
            'tipo'            => $tipo,
            'profesional'     => self::especialidad_label($especialidad),
            'especialidad'    => $especialidad,
            'animal'          => (string) get_post_meta($post_id, self::META_ANIMAL_NOMBRE, true),
            'familia'         => $familia_nombre,
            'tutor'           => $familia_user ? Terranima_Auth::get_display_name($familia_user) : '',
            'familiaUserId'   => $familia_id,
            'estado'          => (string) get_post_meta($post_id, self::META_ESTADO, true),
            'notas'           => $post->post_content !== '' ? $post->post_content : null,
            'soloProfesional' => (bool) get_post_meta($post_id, self::META_SOLO_PROFESIONAL, true),
            'fechaPropuesta'  => ($propuesta_fecha = (string) get_post_meta($post_id, self::META_FECHA_PROPUESTA, true)) !== '' ? $propuesta_fecha : null,
            'horaPropuesta'   => ($propuesta_hora = (string) get_post_meta($post_id, self::META_HORA_PROPUESTA, true)) !== '' ? $propuesta_hora : null,
            'direccion'       => $familia_id
                ? (string) get_user_meta($familia_id, Terranima_Roles::META_DIRECCION, true)
                : '',
        );
    }

    /**
     * @param array<string, mixed> $args
     * @return array<int, array<string, mixed>>
     */
    public static function query($args = array())
    {
        $meta_query = array('relation' => 'AND');

        if (!empty($args['familia_user_id'])) {
            $meta_query[] = array(
                'key'   => self::META_FAMILIA_USER,
                'value' => (int) $args['familia_user_id'],
                'type'  => 'NUMERIC',
            );
        }

        if (!empty($args['familia_user_ids']) && is_array($args['familia_user_ids'])) {
            $familia_ids = array_values(array_filter(array_map('intval', $args['familia_user_ids'])));
            if (empty($familia_ids)) {
                return array();
            }
            $meta_query[] = array(
                'key'     => self::META_FAMILIA_USER,
                'value'   => $familia_ids,
                'compare' => 'IN',
                'type'    => 'NUMERIC',
            );
        }

        if (!empty($args['especialidad'])) {
            $meta_query[] = array(
                'key'   => self::META_ESPECIALIDAD,
                'value' => self::especialidad_slug($args['especialidad']),
            );
        }

        if (!empty($args['estado'])) {
            $estados = is_array($args['estado']) ? $args['estado'] : array($args['estado']);
            $meta_query[] = array(
                'key'     => self::META_ESTADO,
                'value'   => $estados,
                'compare' => 'IN',
            );
        }

        $q = new WP_Query(
            array(
                'post_type'      => Terranima_CPTs::CITA,
                'post_status'    => 'publish',
                'posts_per_page' => isset($args['limit']) ? (int) $args['limit'] : 100,
                'orderby'        => 'meta_value',
                'meta_key'       => self::META_FECHA,
                'order'          => 'ASC',
                'meta_query'     => count($meta_query) > 1 ? $meta_query : array(),
                'no_found_rows'  => true,
            )
        );

        $out = array();
        foreach ($q->posts as $post) {
            $item = self::serialize($post->ID);
            if ($item) {
                $out[] = $item;
            }
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return int|WP_Error post ID
     */
    public static function create($data)
    {
        $fecha = isset($data['fecha']) ? sanitize_text_field($data['fecha']) : '';
        $hora = isset($data['hora']) ? sanitize_text_field($data['hora']) : '';
        $especialidad = self::especialidad_slug(isset($data['especialidad']) ? $data['especialidad'] : (isset($data['tipo']) ? $data['tipo'] : ''));
        $tipo = isset($data['tipo']) ? sanitize_text_field($data['tipo']) : self::especialidad_label($especialidad);
        $animal = isset($data['animal']) ? sanitize_text_field($data['animal']) : '';
        $notas = isset($data['notas']) ? sanitize_textarea_field($data['notas']) : '';
        $familia_id = isset($data['familia_user_id']) ? (int) $data['familia_user_id'] : get_current_user_id();
        $estado = isset($data['estado']) ? sanitize_text_field($data['estado']) : 'pendiente';
        $solo = !empty($data['soloProfesional']) || !empty($data['solo_profesional']);

        if (function_exists('remove_accents') && strtolower(remove_accents($tipo)) === 'dog cafe') {
            return new WP_Error(
                'terranima_dogcafe_fija',
                __('Dog Café se agenda con el calendario del grupo, no como una cita suelta.', 'terranima-profile'),
                array('status' => 400)
            );
        }

        if ($fecha === '' || $hora === '' || $especialidad === '') {
            return new WP_Error('terranima_cita_invalid', __('Faltan fecha, hora o especialidad.', 'terranima-profile'), array('status' => 400));
        }

        if (!in_array($estado, self::ESTADOS, true)) {
            $estado = 'pendiente';
        }

        $fecha_ok = self::validar_fecha($fecha, $estado);
        if (is_wp_error($fecha_ok)) {
            return $fecha_ok;
        }

        $familia_user = get_user_by('id', $familia_id);
        if (!$familia_user || Terranima_Auth::get_tipo($familia_user) !== Terranima_Roles::TIPO_FAMILIA) {
            return new WP_Error('terranima_cita_familia', __('La familia indicada no es válida.', 'terranima-profile'), array('status' => 400));
        }

        $plan_id = Terranima_Planes::ensure_for_familia($familia_id);
        if (is_wp_error($plan_id)) {
            return $plan_id;
        }
        if (Terranima_Planes::remaining($familia_id) <= 0) {
            return new WP_Error(
                'terranima_plan_agotado',
                __('No quedan sesiones en el plan. Contacta con el equipo para ampliar el bono.', 'terranima-profile'),
                array('status' => 409)
            );
        }

        $title = sprintf('%s · %s %s', $tipo, $fecha, $hora);

        $post_id = wp_insert_post(
            array(
                'post_type'    => Terranima_CPTs::CITA,
                'post_status'  => 'publish',
                'post_title'   => $title,
                'post_content' => $notas,
                'post_author'  => get_current_user_id(),
            ),
            true
        );

        if (is_wp_error($post_id)) {
            return $post_id;
        }

        update_post_meta($post_id, self::META_FECHA, $fecha);
        update_post_meta($post_id, self::META_HORA, $hora);
        update_post_meta($post_id, self::META_ESTADO, $estado);
        update_post_meta($post_id, self::META_ESPECIALIDAD, $especialidad);
        update_post_meta($post_id, self::META_TIPO, $tipo);
        update_post_meta($post_id, self::META_FAMILIA_USER, $familia_id);
        update_post_meta($post_id, self::META_ANIMAL_NOMBRE, $animal);
        update_post_meta($post_id, self::META_SOLO_PROFESIONAL, $solo ? 1 : 0);
        update_post_meta($post_id, 'creado_por', get_current_user_id());

        $prof_id = self::find_profesional_for_especialidad($especialidad, $familia_id);
        if ($prof_id) {
            update_post_meta($post_id, self::META_PROFESIONAL_USER, $prof_id);
        }

        $cupo = Terranima_Planes::consume($familia_id, (int) $post_id);
        if (is_wp_error($cupo)) {
            wp_delete_post((int) $post_id, true);
            return $cupo;
        }

        if (!isset($data['notificar']) || $data['notificar']) {
            Terranima_Cita_Mail::tras_crear((int) $post_id);
        }

        return (int) $post_id;
    }

    /**
     * Cambia fecha y hora y avisa por correo.
     *
     * @param int    $post_id
     * @param string $fecha
     * @param string $hora
     * @return true|WP_Error
     */
    public static function reprogramar($post_id, $fecha, $hora)
    {
        $post = get_post((int) $post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::CITA) {
            return new WP_Error('terranima_cita_not_found', __('Cita no encontrada.', 'terranima-profile'), array('status' => 404));
        }

        $fecha_antes = (string) get_post_meta($post_id, self::META_FECHA, true);
        $hora_antes = (string) get_post_meta($post_id, self::META_HORA, true);
        $fecha = $fecha !== '' ? sanitize_text_field($fecha) : $fecha_antes;
        $hora = $hora !== '' ? sanitize_text_field($hora) : $hora_antes;
        $estado = (string) get_post_meta($post_id, self::META_ESTADO, true);

        if ($hora === '') {
            return new WP_Error('terranima_cita_invalid', __('Faltan fecha, hora o especialidad.', 'terranima-profile'), array('status' => 400));
        }

        $fecha_ok = self::validar_fecha($fecha, $estado === 'completada' ? 'pendiente' : $estado);
        if (is_wp_error($fecha_ok)) {
            return $fecha_ok;
        }

        if ($fecha === $fecha_antes && $hora === $hora_antes) {
            return true;
        }

        self::escribir_horario((int) $post_id, $fecha, $hora);
        self::limpiar_propuesta((int) $post_id);

        Terranima_Cita_Mail::tras_reprogramar((int) $post_id, $fecha_antes, $hora_antes);

        return true;
    }

    /**
     * La familia deja un día alternativo. La cita sigue en su fecha hasta que el profesional acepte.
     *
     * @param int    $post_id
     * @param string $fecha
     * @param string $hora
     * @return true|WP_Error
     */
    public static function proponer_cambio($post_id, $fecha, $hora)
    {
        $post_id = (int) $post_id;
        $post = get_post($post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::CITA) {
            return new WP_Error('terranima_cita_not_found', __('Cita no encontrada.', 'terranima-profile'), array('status' => 404));
        }

        $estado = (string) get_post_meta($post_id, self::META_ESTADO, true);
        if (!in_array($estado, array('pendiente', 'confirmada'), true)) {
            return new WP_Error('terranima_cita_bad_estado', __('Esta cita ya no admite un cambio de día.', 'terranima-profile'), array('status' => 400));
        }

        $fecha = sanitize_text_field($fecha);
        $hora = sanitize_text_field($hora);
        if ($hora === '') {
            return new WP_Error('terranima_cita_invalid', __('Faltan fecha, hora o especialidad.', 'terranima-profile'), array('status' => 400));
        }

        $fecha_ok = self::validar_fecha($fecha, 'pendiente');
        if (is_wp_error($fecha_ok)) {
            return $fecha_ok;
        }

        $actual_fecha = (string) get_post_meta($post_id, self::META_FECHA, true);
        $actual_hora = (string) get_post_meta($post_id, self::META_HORA, true);
        if ($fecha === $actual_fecha && $hora === $actual_hora) {
            return new WP_Error('terranima_cita_igual', __('Ese ya es el día de la cita.', 'terranima-profile'), array('status' => 400));
        }

        update_post_meta($post_id, self::META_FECHA_PROPUESTA, $fecha);
        update_post_meta($post_id, self::META_HORA_PROPUESTA, $hora);
        Terranima_Cita_Mail::tras_propuesta_familia($post_id);

        return true;
    }

    /**
     * El profesional no mantiene el día pedido: la cita pasa al nuevo día y queda confirmada.
     *
     * @param int    $post_id
     * @param string $fecha
     * @param string $hora
     * @return true|WP_Error
     */
    public static function confirmar_en_nuevo_dia($post_id, $fecha, $hora)
    {
        $post_id = (int) $post_id;
        $post = get_post($post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::CITA) {
            return new WP_Error('terranima_cita_not_found', __('Cita no encontrada.', 'terranima-profile'), array('status' => 404));
        }

        $estado = (string) get_post_meta($post_id, self::META_ESTADO, true);
        if (!in_array($estado, array('pendiente', 'confirmada'), true)) {
            return new WP_Error('terranima_cita_bad_estado', __('Esta cita ya no admite un cambio de día.', 'terranima-profile'), array('status' => 400));
        }

        $fecha = sanitize_text_field($fecha);
        $hora = sanitize_text_field($hora);
        if ($hora === '') {
            return new WP_Error('terranima_cita_invalid', __('Faltan fecha, hora o especialidad.', 'terranima-profile'), array('status' => 400));
        }

        $fecha_ok = self::validar_fecha($fecha, 'pendiente');
        if (is_wp_error($fecha_ok)) {
            return $fecha_ok;
        }

        $fecha_antes = (string) get_post_meta($post_id, self::META_FECHA, true);
        $hora_antes = (string) get_post_meta($post_id, self::META_HORA, true);
        self::escribir_horario($post_id, $fecha, $hora);
        self::limpiar_propuesta($post_id);

        if ($estado === 'pendiente') {
            update_post_meta($post_id, self::META_ESTADO, 'confirmada');
        }

        Terranima_Cita_Mail::tras_dia_propuesto($post_id, $fecha_antes, $hora_antes);

        return true;
    }

    /**
     * @param int $post_id
     * @return true|WP_Error
     */
    public static function aceptar_propuesta($post_id)
    {
        $post_id = (int) $post_id;
        $fecha = (string) get_post_meta($post_id, self::META_FECHA_PROPUESTA, true);
        $hora = (string) get_post_meta($post_id, self::META_HORA_PROPUESTA, true);
        if ($fecha === '' || $hora === '') {
            return new WP_Error('terranima_cita_sin_propuesta', __('No hay un cambio de día pendiente.', 'terranima-profile'), array('status' => 400));
        }

        $fecha_ok = self::validar_fecha($fecha, 'pendiente');
        if (is_wp_error($fecha_ok)) {
            return $fecha_ok;
        }

        $fecha_antes = (string) get_post_meta($post_id, self::META_FECHA, true);
        $hora_antes = (string) get_post_meta($post_id, self::META_HORA, true);
        $estado = (string) get_post_meta($post_id, self::META_ESTADO, true);
        self::escribir_horario($post_id, $fecha, $hora);
        self::limpiar_propuesta($post_id);

        if ($estado === 'pendiente') {
            return self::set_estado($post_id, 'confirmada');
        }

        Terranima_Cita_Mail::tras_reprogramar($post_id, $fecha_antes, $hora_antes);

        return true;
    }

    /**
     * @param int $post_id
     * @return true|WP_Error
     */
    public static function descartar_propuesta($post_id)
    {
        $post_id = (int) $post_id;
        $fecha = (string) get_post_meta($post_id, self::META_FECHA_PROPUESTA, true);
        if ($fecha === '') {
            return new WP_Error('terranima_cita_sin_propuesta', __('No hay un cambio de día pendiente.', 'terranima-profile'), array('status' => 400));
        }

        self::limpiar_propuesta($post_id);
        Terranima_Cita_Mail::tras_propuesta_descartada($post_id);

        return true;
    }

    /**
     * @param int    $post_id
     * @param string $fecha
     * @param string $hora
     */
    private static function escribir_horario($post_id, $fecha, $hora)
    {
        update_post_meta($post_id, self::META_FECHA, $fecha);
        update_post_meta($post_id, self::META_HORA, $hora);
        $tipo = (string) get_post_meta($post_id, self::META_TIPO, true);
        wp_update_post(
            array(
                'ID'         => (int) $post_id,
                'post_title' => sprintf('%s · %s %s', $tipo, $fecha, $hora),
            )
        );
    }

    /**
     * @param int $post_id
     */
    private static function limpiar_propuesta($post_id)
    {
        delete_post_meta($post_id, self::META_FECHA_PROPUESTA);
        delete_post_meta($post_id, self::META_HORA_PROPUESTA);
    }

    /**
     * Hoy y los 30 días siguientes. Una cita ya completada puede quedar en el historial.
     *
     * @param string $fecha
     * @param string $estado
     * @return true|WP_Error
     */
    public static function validar_fecha($fecha, $estado = 'pendiente')
    {
        $hoy = current_time('Y-m-d');
        $tz = wp_timezone();
        $inicio = date_create_immutable($hoy . ' 12:00:00', $tz);
        $limite = $inicio ? $inicio->modify('+30 days')->format('Y-m-d') : $hoy;
        $fecha_ok = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha);
        $pasada_de_historial = $fecha_ok && $fecha < $hoy && $estado === 'completada';
        if (!$fecha_ok || $fecha > $limite || ($fecha < $hoy && !$pasada_de_historial)) {
            return new WP_Error(
                'terranima_cita_fecha',
                __('La cita tiene que ser entre hoy y los próximos 30 días.', 'terranima-profile'),
                array('status' => 400)
            );
        }

        return true;
    }

    /**
     * @param int    $post_id
     * @param string $estado
     * @return true|WP_Error
     */
    public static function set_estado($post_id, $estado)
    {
        $post = get_post($post_id);
        if (!$post || $post->post_type !== Terranima_CPTs::CITA) {
            return new WP_Error('terranima_cita_not_found', __('Cita no encontrada.', 'terranima-profile'), array('status' => 404));
        }

        $estado = sanitize_text_field($estado);
        if (!in_array($estado, self::ESTADOS, true)) {
            return new WP_Error('terranima_cita_bad_estado', __('Estado no válido.', 'terranima-profile'), array('status' => 400));
        }

        $prev = (string) get_post_meta($post_id, self::META_ESTADO, true);
        update_post_meta($post_id, self::META_ESTADO, $estado);

        if (in_array($estado, array('cancelada', 'rechazada'), true) && !in_array($prev, array('cancelada', 'rechazada'), true)) {
            Terranima_Planes::restore($post_id);
        }

        if (in_array($estado, array('cancelada', 'rechazada', 'completada'), true)) {
            self::limpiar_propuesta($post_id);
        }

        if ($prev !== $estado) {
            Terranima_Cita_Mail::tras_estado((int) $post_id, $prev, $estado);
        }

        return true;
    }

    /**
     * Preferencia: profesional asignado a la familia; si no, el primero activo de esa especialidad.
     *
     * @param string $especialidad_slug
     * @param int    $familia_id
     * @return int user ID or 0
     */
    public static function find_profesional_for_especialidad($especialidad_slug, $familia_id = 0)
    {
        $especialidad_slug = self::especialidad_slug($especialidad_slug);
        $familia_id = (int) $familia_id;

        if ($familia_id > 0) {
            $assigned = Terranima_Asignaciones::profesional_id_for_especialidad($familia_id, $especialidad_slug);
            if ($assigned > 0) {
                return $assigned;
            }
        }

        $ids = Terranima_Asignaciones::ids_activos_por_especialidad($especialidad_slug);
        if (empty($ids)) {
            return 0;
        }

        return (int) $ids[0];
    }

    /**
     * ¿Puede el usuario actual gestionar esta cita?
     *
     * @param int $post_id
     * @return bool
     */
    public static function current_user_can_manage($post_id)
    {
        $user = wp_get_current_user();
        if (!$user->exists() || !Terranima_Auth::user_can_access($user)) {
            return false;
        }

        $tipo = Terranima_Auth::get_tipo($user);
        $familia_id = (int) get_post_meta($post_id, self::META_FAMILIA_USER, true);

        if ($tipo === Terranima_Roles::TIPO_PROFESIONAL) {
            $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
            $cita_esp = (string) get_post_meta($post_id, self::META_ESPECIALIDAD, true);
            if ($esp === '' || $esp !== $cita_esp) {
                return false;
            }
            return Terranima_Asignaciones::profesional_is_assigned_to_familia((int) $user->ID, $familia_id);
        }

        return $familia_id === (int) $user->ID;
    }
}
