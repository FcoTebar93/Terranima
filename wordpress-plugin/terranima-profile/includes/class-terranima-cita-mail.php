<?php
/**
 * Avisos por correo de citas (wp_mail / WP Mail SMTP).
 *
 * El fallo del correo no deshace la cita.
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Cita_Mail
{
    /**
     * @param int $post_id
     */
    public static function tras_crear($post_id)
    {
        if (self::en_silencio()) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita) {
            return;
        }

        $estado = (string) $cita['estado'];
        if ($estado === 'confirmada') {
            self::a_familia(
                $cita,
                sprintf(
                    /* translators: 1: appointment type, 2: when */
                    __('Cita confirmada · %1$s · %2$s', 'terranima-profile'),
                    $cita['tipo'],
                    self::cuando($cita['fecha'], $cita['hora'])
                ),
                self::cuerpo(
                    __('Hola,', 'terranima-profile'),
                    __('Tienes una cita confirmada con el equipo.', 'terranima-profile'),
                    $cita
                )
            );
            return;
        }

        if ($estado !== 'pendiente') {
            return;
        }

        self::a_familia(
            $cita,
            sprintf(
                /* translators: 1: appointment type, 2: when */
                __('Solicitud de cita recibida · %1$s · %2$s', 'terranima-profile'),
                $cita['tipo'],
                self::cuando($cita['fecha'], $cita['hora'])
            ),
            self::cuerpo(
                __('Hola,', 'terranima-profile'),
                __('Hemos registrado tu solicitud. Queda pendiente de confirmación del equipo.', 'terranima-profile'),
                $cita
            )
        );

        self::a_profesional(
            (int) $post_id,
            $cita,
            sprintf(
                /* translators: %s: family name */
                __('Nueva solicitud de cita · %s', 'terranima-profile'),
                $cita['familia'] !== '' ? $cita['familia'] : __('Familia', 'terranima-profile')
            ),
            self::cuerpo(
                __('Hola,', 'terranima-profile'),
                __('Una familia ha pedido una cita. Puedes aceptarla o rechazarla desde el área profesional.', 'terranima-profile'),
                $cita
            )
        );
    }

    /**
     * @param int    $post_id
     * @param string $anterior
     * @param string $nuevo
     */
    public static function tras_estado($post_id, $anterior, $nuevo)
    {
        if (self::en_silencio() || $anterior === $nuevo) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita) {
            return;
        }

        if ($nuevo === 'confirmada') {
            self::a_familia(
                $cita,
                sprintf(
                    /* translators: 1: appointment type, 2: when */
                    __('Tu cita ha sido confirmada · %1$s · %2$s', 'terranima-profile'),
                    $cita['tipo'],
                    self::cuando($cita['fecha'], $cita['hora'])
                ),
                self::cuerpo(
                    __('Hola,', 'terranima-profile'),
                    __('El equipo ha confirmado tu cita.', 'terranima-profile'),
                    $cita
                )
            );
            return;
        }

        if ($nuevo === 'rechazada') {
            self::a_familia(
                $cita,
                sprintf(
                    /* translators: %s: when */
                    __('Tu solicitud de cita no se ha confirmado · %s', 'terranima-profile'),
                    self::cuando($cita['fecha'], $cita['hora'])
                ),
                self::cuerpo(
                    __('Hola,', 'terranima-profile'),
                    __('El equipo no ha podido aceptar esta solicitud. La sesión vuelve a tu bono.', 'terranima-profile'),
                    $cita
                )
            );
            return;
        }

        if ($nuevo !== 'cancelada') {
            return;
        }

        $cuando = self::cuando($cita['fecha'], $cita['hora']);
        $actor = Terranima_Auth::get_tipo();
        if ($actor === Terranima_Roles::TIPO_FAMILIA) {
            self::a_profesional(
                (int) $post_id,
                $cita,
                sprintf(
                    /* translators: 1: family name, 2: when */
                    __('Cita cancelada · %1$s · %2$s', 'terranima-profile'),
                    $cita['familia'] !== '' ? $cita['familia'] : __('Familia', 'terranima-profile'),
                    $cuando
                ),
                self::cuerpo(
                    __('Hola,', 'terranima-profile'),
                    __('La familia ha cancelado esta cita. La sesión vuelve a su bono.', 'terranima-profile'),
                    $cita
                )
            );
            return;
        }

        self::a_familia(
            $cita,
            sprintf(
                /* translators: %s: when */
                __('Cita cancelada · %s', 'terranima-profile'),
                $cuando
            ),
            self::cuerpo(
                __('Hola,', 'terranima-profile'),
                __('Esta cita ha quedado cancelada. La sesión vuelve a tu bono.', 'terranima-profile'),
                $cita
            )
        );
    }

    /**
     * @param int    $post_id
     * @param string $fecha_antes
     * @param string $hora_antes
     */
    public static function tras_reprogramar($post_id, $fecha_antes, $hora_antes)
    {
        if (self::en_silencio()) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita) {
            return;
        }

        $antes = self::cuando($fecha_antes, $hora_antes);
        $ahora = self::cuando($cita['fecha'], $cita['hora']);
        $intro = sprintf(
            /* translators: 1: previous slot, 2: new slot */
            __('La cita cambia de día. Antes era el %1$s. Ahora es el %2$s.', 'terranima-profile'),
            $antes,
            $ahora
        );
        $asunto = sprintf(
            /* translators: %s: new slot */
            __('Cita reprogramada · %s', 'terranima-profile'),
            $ahora
        );
        $cuerpo = self::cuerpo(__('Hola,', 'terranima-profile'), $intro, $cita);

        self::a_familia($cita, $asunto, $cuerpo);

        $prof_id = (int) get_post_meta((int) $post_id, Terranima_Citas::META_PROFESIONAL_USER, true);
        if ($prof_id > 0 && $prof_id !== (int) get_current_user_id()) {
            self::a_profesional((int) $post_id, $cita, $asunto, $cuerpo);
        }
    }

    /**
     * La familia pide otro día. El profesional decide.
     *
     * @param int $post_id
     */
    public static function tras_propuesta_familia($post_id)
    {
        if (self::en_silencio()) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita || empty($cita['fechaPropuesta'])) {
            return;
        }

        $propuesta = self::cuando($cita['fechaPropuesta'], isset($cita['horaPropuesta']) ? $cita['horaPropuesta'] : '');
        $actual = self::cuando($cita['fecha'], $cita['hora']);
        $intro = sprintf(
            /* translators: 1: proposed slot, 2: current slot */
            __('La familia propone pasar la cita al %1$s. El día actual (%2$s) se mantiene hasta que aceptes el cambio.', 'terranima-profile'),
            $propuesta,
            $actual
        );
        self::a_profesional(
            (int) $post_id,
            $cita,
            sprintf(
                /* translators: %s: proposed slot */
                __('Cambio de día propuesto · %s', 'terranima-profile'),
                $propuesta
            ),
            self::cuerpo(__('Hola,', 'terranima-profile'), $intro, $cita)
        );
    }

    /**
     * El profesional asigna otro día y la cita queda confirmada.
     *
     * @param int    $post_id
     * @param string $fecha_antes
     * @param string $hora_antes
     */
    public static function tras_dia_propuesto($post_id, $fecha_antes, $hora_antes)
    {
        if (self::en_silencio()) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita) {
            return;
        }

        $ahora = self::cuando($cita['fecha'], $cita['hora']);
        $antes = self::cuando($fecha_antes, $hora_antes);
        $intro = sprintf(
            /* translators: 1: previous slot, 2: new slot */
            __('No hemos podido mantener el %1$s. Tu cita queda confirmada el %2$s.', 'terranima-profile'),
            $antes,
            $ahora
        );
        self::a_familia(
            $cita,
            sprintf(
                /* translators: %s: new slot */
                __('Tu cita queda el %s', 'terranima-profile'),
                $ahora
            ),
            self::cuerpo(__('Hola,', 'terranima-profile'), $intro, $cita)
        );
    }

    /**
     * @param int $post_id
     */
    public static function tras_propuesta_descartada($post_id)
    {
        if (self::en_silencio()) {
            return;
        }

        $cita = Terranima_Citas::serialize((int) $post_id);
        if (!$cita) {
            return;
        }

        $actual = self::cuando($cita['fecha'], $cita['hora']);
        self::a_familia(
            $cita,
            sprintf(
                /* translators: %s: current slot */
                __('Seguimos con la cita del %s', 'terranima-profile'),
                $actual
            ),
            self::cuerpo(
                __('Hola,', 'terranima-profile'),
                sprintf(
                    /* translators: %s: current slot */
                    __('El cambio de día no se ha aplicado. La cita sigue el %s.', 'terranima-profile'),
                    $actual
                ),
                $cita
            )
        );
    }

    /**
     * @return bool
     */
    private static function en_silencio()
    {
        $cli = defined('WP_CLI') && WP_CLI;
        return (bool) apply_filters('terranima_cita_mail_silencio', $cli);
    }

    /**
     * @param array<string, mixed> $cita
     * @param string               $saludo
     * @param string               $intro
     * @return string
     */
    private static function cuerpo($saludo, $intro, $cita)
    {
        $lineas = array($saludo, '', $intro, '', self::detalles($cita));
        $url = home_url('/profile');
        if ($url) {
            $lineas[] = '';
            $lineas[] = sprintf(
                /* translators: %s: profile URL */
                __('Puedes verla en %s', 'terranima-profile'),
                $url
            );
        }
        return implode("\n", $lineas);
    }

    /**
     * @param array<string, mixed> $cita
     * @return string
     */
    private static function detalles($cita)
    {
        $lineas = array(
            __('Tipo: ', 'terranima-profile') . $cita['tipo'],
            __('Cuándo: ', 'terranima-profile') . self::cuando($cita['fecha'], $cita['hora']),
        );
        if (!empty($cita['animal'])) {
            $lineas[] = __('Animal: ', 'terranima-profile') . $cita['animal'];
        }
        if (!empty($cita['familia'])) {
            $lineas[] = __('Familia: ', 'terranima-profile') . $cita['familia'];
        }
        if (!empty($cita['notas'])) {
            $lineas[] = __('Notas: ', 'terranima-profile') . $cita['notas'];
        }
        return implode("\n", $lineas);
    }

    /**
     * @param string $fecha
     * @param string $hora
     * @return string
     */
    private static function cuando($fecha, $hora)
    {
        $ts = strtotime($fecha . ' 12:00:00');
        $dia = $ts ? wp_date('j/m/Y', $ts) : $fecha;
        $hora = trim((string) $hora);
        if ($hora === '') {
            return $dia;
        }
        return $dia . ' ' . sprintf(
            /* translators: %s: time */
            __('a las %s', 'terranima-profile'),
            $hora
        );
    }

    /**
     * @param array<string, mixed> $cita
     * @param string               $asunto
     * @param string               $cuerpo
     */
    private static function a_familia($cita, $asunto, $cuerpo)
    {
        $user = get_user_by('id', (int) $cita['familiaUserId']);
        if (!$user) {
            return;
        }
        $reply = '';
        $prof_id = (int) get_post_meta((int) $cita['id'], Terranima_Citas::META_PROFESIONAL_USER, true);
        $prof = $prof_id ? get_user_by('id', $prof_id) : false;
        if ($prof && is_email($prof->user_email)) {
            $reply = $prof->user_email;
        }
        self::enviar($user->user_email, $asunto, $cuerpo, $reply);
    }

    /**
     * @param int                  $post_id
     * @param array<string, mixed> $cita
     * @param string               $asunto
     * @param string               $cuerpo
     */
    private static function a_profesional($post_id, $cita, $asunto, $cuerpo)
    {
        unset($cita);
        $prof_id = (int) get_post_meta($post_id, Terranima_Citas::META_PROFESIONAL_USER, true);
        $prof = $prof_id ? get_user_by('id', $prof_id) : false;
        if (!$prof) {
            return;
        }
        $reply = '';
        $familia = get_user_by('id', (int) get_post_meta($post_id, Terranima_Citas::META_FAMILIA_USER, true));
        if ($familia && is_email($familia->user_email)) {
            $reply = $familia->user_email;
        }
        self::enviar($prof->user_email, $asunto, $cuerpo, $reply);
    }

    /**
     * @param string $to
     * @param string $asunto
     * @param string $cuerpo
     * @param string $reply_to
     */
    private static function enviar($to, $asunto, $cuerpo, $reply_to = '')
    {
        if (!is_email($to)) {
            return;
        }

        $headers = array('Content-Type: text/plain; charset=UTF-8');
        if ($reply_to !== '' && is_email($reply_to)) {
            $headers[] = 'Reply-To: ' . $reply_to;
        }

        $sent = wp_mail($to, $asunto, $cuerpo, $headers);
        if (!$sent) {
            error_log('Terranima: no se pudo enviar el aviso de cita a ' . $to);
        }
    }
}
