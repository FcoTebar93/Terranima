<?php
/**
 * Chat (conversaciones + mensajes en tablas custom).
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_Chat
{
    /**
     * @param int $conversation_id
     * @return array<string, mixed>|null
     */
    public static function serialize_conversation($conversation_id, $include_messages = false)
    {
        global $wpdb;
        $table = Terranima_DB::table_conversations();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $conversation_id), ARRAY_A);
        if (!$row) {
            return null;
        }

        $familia_id = (int) $row['familia_user_id'];
        $familia_user = get_user_by('id', $familia_id);
        $familia_nombre = $familia_user
            ? ((string) get_user_meta($familia_id, Terranima_Roles::META_NOMBRE_FAMILIA, true) ?: Terranima_Auth::get_display_name($familia_user))
            : '';
        $tutor = $familia_user ? Terranima_Auth::get_display_name($familia_user) : '';
        $direccion = $familia_id ? (string) get_user_meta($familia_id, Terranima_Roles::META_DIRECCION, true) : '';
        $especialidad_slug = (string) $row['especialidad'];
        $especialidad = Terranima_Auth::especialidad_label($especialidad_slug) ?: $especialidad_slug;
        $ambito = (string) $row['ambito'];
        $animal = !empty($row['animal_nombre']) ? (string) $row['animal_nombre'] : null;
        $is_equipo = $ambito === 'equipo';
        $is_dogcafe = $ambito === 'dogcafe';

        $user_id = get_current_user_id();
        $tipo = Terranima_Auth::get_tipo();
        $no_leidos = self::unread_count((int) $row['id'], $user_id);

        $creator_id = $row['profesional_user_id'] ? (int) $row['profesional_user_id'] : 0;
        $participantes = array();
        if ($is_equipo && $familia_id > 0) {
            foreach (Terranima_Asignaciones::get_equipo($familia_id) as $miembro) {
                $participantes[] = $miembro['nombre'] . ' · ' . $miembro['especialidad'];
            }
        }
        if ($is_dogcafe && class_exists('Terranima_Dogcafe')) {
            foreach (Terranima_Dogcafe::familia_ids_del_grupo($especialidad_slug) as $fid) {
                $fu = get_user_by('id', $fid);
                if ($fu) {
                    $participantes[] = (string) get_user_meta($fid, Terranima_Roles::META_NOMBRE_FAMILIA, true) ?: Terranima_Auth::get_display_name($fu);
                }
            }
        }

        $nombre_chat = $especialidad;
        $label_chat = $especialidad;
        $subtitulo = 'Chat familiar';
        $kind = 'cliente';
        if ($is_equipo) {
            $nombre_chat = $familia_nombre ?: 'Caso';
            $label_chat = 'Equipo';
            $subtitulo = 'Chat del equipo';
            $kind = 'equipo';
        } elseif ($is_dogcafe) {
            $grupo = class_exists('Terranima_Dogcafe') ? Terranima_Dogcafe::grupo($especialidad_slug) : null;
            $nombre_chat = $grupo && !empty($grupo['nombre']) ? ('Dog Café · ' . $grupo['nombre']) : 'Dog Café';
            $label_chat = 'Dog Café';
            $subtitulo = 'Chat del grupo';
            $kind = 'dogcafe';
        }

        $payload = array(
            'id'               => (string) $row['id'],
            'nombre'           => $nombre_chat,
            'especialidad'     => $is_equipo ? 'caso' : $especialidad_slug,
            'especialidadLabel'=> $label_chat,
            'ambito'           => $ambito,
            'kind'             => $kind,
            'animal'           => $animal,
            'subtitulo'        => $subtitulo,
            'participantes'    => $participantes,
            'familiaUserId'    => $familia_id ?: null,
            'familiaNombre'    => $familia_nombre,
            'tutor'            => $tutor,
            'direccion'        => $direccion,
            'profesionalUserId'=> $creator_id ?: null,
            'peerUserId'       => null,
            'peerNombre'       => '',
            'peerEspecialidad' => '',
            'noLeidos'         => $no_leidos,
            'enLinea'          => false,
            'updatedAt'        => (string) $row['updated_at'],
        );

        $messages = self::list_messages((int) $row['id']);
        $last = end($messages);
        $payload['preview'] = '';
        if ($last) {
            $payload['preview'] = ($is_equipo && empty($last['mio']) && $last['autorNombre'] !== '')
                ? ($last['autorNombre'] . ': ' . $last['texto'])
                : $last['texto'];
        }
        $payload['previewAutor'] = $last ? $last['autor'] : null;
        $payload['previewHora'] = $last ? $last['hora'] : '';
        $payload['previewFecha'] = $last ? $last['fecha'] : '';

        if ($include_messages) {
            $payload['mensajes'] = $messages;
        } else {
            $payload['mensajes'] = array();
        }

        unset($tipo);
        return $payload;
    }

    /**
     * @param int $user_id
     * @return array<int, array<string, mixed>>
     */
    public static function list_for_current_user()
    {
        global $wpdb;
        $user = wp_get_current_user();
        $tipo = Terranima_Auth::get_tipo($user);
        $table = Terranima_DB::table_conversations();

        if ($tipo === Terranima_Roles::TIPO_PROFESIONAL) {
            $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
            $familia_ids = Terranima_Asignaciones::familia_ids_for_profesional($user);
            foreach ($familia_ids as $fid) {
                self::ensure_caso((int) $fid);
            }
            $caso_sql = '0';
            if (!empty($familia_ids)) {
                $caso_sql = implode(',', array_map('intval', $familia_ids));
            }
            $grupos_visibles = self::grupos_dogcafe_visibles($user);
            foreach ($grupos_visibles as $gid) {
                self::ensure_dogcafe($gid);
            }
            $grupo_sql = "'-'";
            if (!empty($grupos_visibles)) {
                $grupo_sql = implode(',', array_map(function ($gid) {
                    return "'" . esc_sql($gid) . "'";
                }, $grupos_visibles));
            }
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id, familia_user_id, ambito FROM {$table}
                    WHERE (especialidad = %s AND ambito <> 'equipo' AND ambito <> 'dogcafe' AND familia_user_id IN ({$caso_sql}))
                       OR (ambito = 'equipo' AND (peer_user_id IS NULL OR peer_user_id = 0) AND familia_user_id IN ({$caso_sql}))
                       OR (ambito = 'dogcafe' AND especialidad IN ({$grupo_sql}))
                    ORDER BY updated_at DESC LIMIT 100",
                    $esp
                ),
                ARRAY_A
            );
        } else {
            // Las familias nunca ven el chat interno del equipo.
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT id FROM {$table} WHERE familia_user_id = %d AND ambito <> 'equipo' AND ambito <> 'dogcafe' ORDER BY updated_at DESC LIMIT 100",
                    (int) $user->ID
                ),
                ARRAY_A
            );
            if (class_exists('Terranima_Dogcafe')) {
                $grupo = Terranima_Dogcafe::grupo_id_de_familia((int) $user->ID);
                if ($grupo !== '' && Terranima_Dogcafe::familia_tiene_plan_grupal((int) $user->ID)) {
                    $dog_id = self::ensure_dogcafe($grupo);
                    if ($dog_id > 0) {
                        $rows[] = array('id' => $dog_id);
                    }
                }
            }
        }

        $out = array();
        foreach ($rows as $row) {
            $item = self::serialize_conversation((int) $row['id'], false);
            if ($item) {
                $out[] = $item;
            }
        }
        return $out;
    }

    /**
     * Un chat de equipo por familia. Lo ven las profesionales asignadas ahora; la familia no.
     *
     * @param int $familia_id
     * @return int
     */
    public static function ensure_caso($familia_id)
    {
        global $wpdb;

        $familia_id = (int) $familia_id;
        if ($familia_id <= 0) {
            return 0;
        }

        $table = Terranima_DB::table_conversations();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table}
                WHERE ambito = 'equipo' AND familia_user_id = %d AND (peer_user_id IS NULL OR peer_user_id = 0)
                ORDER BY id ASC LIMIT 1",
                $familia_id
            )
        );
        if ($existing) {
            return (int) $existing;
        }

        $now = current_time('mysql');
        $wpdb->insert(
            $table,
            array(
                'familia_user_id' => $familia_id,
                'especialidad'    => 'caso',
                'ambito'          => 'equipo',
                'created_at'      => $now,
                'updated_at'      => $now,
            ),
            array('%d', '%s', '%s', '%s', '%s')
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * Un chat por grupo Dog Café. Lo ven las familias del grupo y el equipo que las acompaña.
     *
     * @param string $grupo_id
     * @return int
     */
    public static function ensure_dogcafe($grupo_id)
    {
        global $wpdb;

        $grupo_id = sanitize_key((string) $grupo_id);
        if ($grupo_id === '' || !class_exists('Terranima_Dogcafe') || !Terranima_Dogcafe::grupo($grupo_id)) {
            return 0;
        }

        $table = Terranima_DB::table_conversations();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE ambito = 'dogcafe' AND especialidad = %s ORDER BY id ASC LIMIT 1",
                $grupo_id
            )
        );
        if ($existing) {
            return (int) $existing;
        }

        $grupo = Terranima_Dogcafe::grupo($grupo_id);
        $now = current_time('mysql');
        $wpdb->insert(
            $table,
            array(
                'familia_user_id' => 0,
                'especialidad'    => $grupo_id,
                'ambito'          => 'dogcafe',
                'animal_nombre'   => $grupo && !empty($grupo['nombre']) ? (string) $grupo['nombre'] : strtoupper($grupo_id),
                'created_at'      => $now,
                'updated_at'      => $now,
            ),
            array('%d', '%s', '%s', '%s', '%s', '%s')
        );

        return (int) $wpdb->insert_id;
    }

    /**
     * @param WP_User $user
     * @return string[]
     */
    public static function grupos_dogcafe_visibles($user)
    {
        if (!$user instanceof WP_User || !class_exists('Terranima_Dogcafe')) {
            return array();
        }
        if (user_can($user, 'manage_options')) {
            return Terranima_Dogcafe::letras();
        }
        $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
        if ($esp === 'psicologia') {
            return Terranima_Dogcafe::letras();
        }

        $out = array();
        foreach (Terranima_Asignaciones::familia_ids_for_profesional($user) as $fid) {
            $gid = Terranima_Dogcafe::grupo_id_de_familia((int) $fid);
            if ($gid !== '' && !in_array($gid, $out, true)) {
                $out[] = $gid;
            }
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return int|WP_Error conversation id
     */
    public static function create_conversation($data)
    {
        global $wpdb;

        $user = wp_get_current_user();
        $tipo = Terranima_Auth::get_tipo($user);

        $familia_id = isset($data['familia_user_id']) ? (int) $data['familia_user_id'] : 0;
        $especialidad = isset($data['especialidad']) ? sanitize_key($data['especialidad']) : '';
        $ambito = isset($data['ambito']) ? sanitize_key($data['ambito']) : 'familia';
        $kind = isset($data['kind']) ? sanitize_key($data['kind']) : '';

        if ($ambito === 'equipo' || $kind === 'equipo') {
            if ($tipo !== Terranima_Roles::TIPO_PROFESIONAL) {
                return new WP_Error('terranima_forbidden', __('El chat interno es solo para el equipo.', 'terranima-profile'), array('status' => 403));
            }
            if ($familia_id <= 0) {
                return new WP_Error('terranima_chat_familia', __('Selecciona una familia.', 'terranima-profile'), array('status' => 400));
            }
            if (!Terranima_Asignaciones::profesional_is_assigned_to_familia((int) $user->ID, $familia_id)) {
                return new WP_Error(
                    'terranima_chat_not_assigned',
                    __('Solo puedes abrir el chat de las familias asignadas a ti.', 'terranima-profile'),
                    array('status' => 403)
                );
            }
            $id = self::ensure_caso($familia_id);
            if ($id <= 0) {
                return new WP_Error('terranima_chat_create', __('No se pudo crear el chat.', 'terranima-profile'), array('status' => 500));
            }
            return $id;
        }

        if ($tipo === Terranima_Roles::TIPO_PROFESIONAL) {
            $especialidad = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
            if (!$familia_id) {
                return new WP_Error('terranima_chat_familia', __('Selecciona una familia.', 'terranima-profile'), array('status' => 400));
            }
            if (!Terranima_Asignaciones::profesional_is_assigned_to_familia((int) $user->ID, (int) $familia_id)) {
                return new WP_Error(
                    'terranima_chat_not_assigned',
                    __('Solo puedes abrir chat con familias asignadas a ti.', 'terranima-profile'),
                    array('status' => 403)
                );
            }
            $profesional_id = (int) $user->ID;
        } else {
            $familia_id = (int) $user->ID;
            if ($especialidad === '') {
                return new WP_Error('terranima_chat_esp', __('Indica la especialidad.', 'terranima-profile'), array('status' => 400));
            }
            // Map label to slug if needed.
            $especialidad = Terranima_Citas::especialidad_slug($especialidad);
            $profesional_id = Terranima_Citas::find_profesional_for_especialidad($especialidad, $familia_id) ?: null;
        }

        // Un hilo por cliente y especialidad (sin separar por animal).
        $ambito = 'familia';
        $table = Terranima_DB::table_conversations();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM {$table} WHERE familia_user_id = %d AND especialidad = %s AND ambito <> 'equipo' AND ambito <> 'dogcafe' ORDER BY updated_at DESC, id DESC LIMIT 1",
                $familia_id,
                $especialidad
            )
        );

        if ($existing) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET ambito = 'familia', animal_nombre = NULL, animal_id = NULL WHERE id = %d",
                    (int) $existing
                )
            );
            return (int) $existing;
        }

        $now = current_time('mysql');
        $row = array(
            'familia_user_id' => $familia_id,
            'especialidad'    => $especialidad,
            'ambito'          => $ambito,
            'created_at'      => $now,
            'updated_at'      => $now,
        );
        if ($profesional_id) {
            $row['profesional_user_id'] = (int) $profesional_id;
        }
        $wpdb->insert($table, $row);

        if (!$wpdb->insert_id) {
            return new WP_Error('terranima_chat_create', __('No se pudo crear el chat.', 'terranima-profile'), array('status' => 500));
        }

        return (int) $wpdb->insert_id;
    }

    /**
     * Un hilo por familia y especialidad: fusiona chats antiguos separados por animal.
     */
    public static function consolidate_client_conversations()
    {
        global $wpdb;
        $table = Terranima_DB::table_conversations();
        $messages = Terranima_DB::table_messages();

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            "SELECT id, familia_user_id, especialidad FROM {$table} WHERE ambito <> 'equipo' AND ambito <> 'dogcafe' ORDER BY updated_at DESC, id DESC",
            ARRAY_A
        );
        if (!$rows) {
            return;
        }

        $groups = array();
        foreach ($rows as $row) {
            $key = (int) $row['familia_user_id'] . ':' . (string) $row['especialidad'];
            $groups[$key][] = $row;
        }

        foreach ($groups as $group) {
            $keep_id = (int) $group[0]['id'];
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET ambito = 'familia', animal_nombre = NULL, animal_id = NULL WHERE id = %d",
                    $keep_id
                )
            );

            $extra = array_slice($group, 1);
            foreach ($extra as $other) {
                $other_id = (int) $other['id'];
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$messages} SET conversation_id = %d WHERE conversation_id = %d",
                        $keep_id,
                        $other_id
                    )
                );
                $wpdb->delete($table, array('id' => $other_id), array('%d'));
            }
        }
    }

    /**
     * @param int $conversation_id
     * @return array<int, array<string, mixed>>
     */
    public static function list_messages($conversation_id)
    {
        global $wpdb;
        $table = Terranima_DB::table_messages();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE conversation_id = %d AND deleted_at IS NULL ORDER BY created_at ASC LIMIT 500",
                $conversation_id
            ),
            ARRAY_A
        );

        $out = array();
        foreach ($rows as $row) {
            $sender = get_user_by('id', (int) $row['sender_user_id']);
            $autor = 'cliente';
            $autor_esp = null;
            if ($sender && Terranima_Auth::get_tipo($sender) === Terranima_Roles::TIPO_PROFESIONAL) {
                $autor = 'profesional';
                $esp_slug = (string) get_user_meta($sender->ID, Terranima_Roles::META_ESPECIALIDAD, true);
                $autor_esp = Terranima_Auth::especialidad_label($esp_slug) ?: $esp_slug;
            }
            $ts = strtotime($row['created_at']);
            $out[] = array(
                'id'               => (string) $row['id'],
                'texto'            => (string) $row['body'],
                'autor'            => $autor,
                'autorNombre'      => $sender ? Terranima_Auth::get_display_name($sender) : '',
                'autorEspecialidad'=> $autor_esp,
                'senderId'         => (int) $row['sender_user_id'],
                'mio'              => (int) $row['sender_user_id'] === (int) get_current_user_id(),
                'hora'             => wp_date('H:i', $ts),
                'fecha'            => wp_date('Y-m-d', $ts),
                'leido'            => true,
            );
        }
        return $out;
    }

    /**
     * @param int    $conversation_id
     * @param string $body
     * @return array<string, mixed>|WP_Error
     */
    public static function send_message($conversation_id, $body)
    {
        global $wpdb;

        $body = trim(wp_strip_all_tags((string) $body));
        if ($body === '') {
            return new WP_Error('terranima_chat_empty', __('El mensaje está vacío.', 'terranima-profile'), array('status' => 400));
        }

        if (!self::current_user_can_access($conversation_id)) {
            return new WP_Error('terranima_forbidden', __('No puedes escribir en este chat.', 'terranima-profile'), array('status' => 403));
        }

        $now = current_time('mysql');
        $wpdb->insert(
            Terranima_DB::table_messages(),
            array(
                'conversation_id' => $conversation_id,
                'sender_user_id'  => get_current_user_id(),
                'body'            => $body,
                'created_at'      => $now,
            ),
            array('%d', '%d', '%s', '%s')
        );

        if (!$wpdb->insert_id) {
            return new WP_Error('terranima_chat_send', __('No se pudo enviar el mensaje.', 'terranima-profile'), array('status' => 500));
        }

        $wpdb->update(
            Terranima_DB::table_conversations(),
            array('updated_at' => $now),
            array('id' => $conversation_id),
            array('%s'),
            array('%d')
        );

        // Marcar como leído para el emisor.
        self::mark_read($conversation_id, get_current_user_id());

        $messages = self::list_messages($conversation_id);
        $last = end($messages);
        return $last ?: array();
    }

    /**
     * @param int $conversation_id
     * @param int $user_id
     * @return int
     */
    public static function unread_count($conversation_id, $user_id)
    {
        global $wpdb;
        $messages = Terranima_DB::table_messages();
        $reads = Terranima_DB::table_message_reads();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(m.id) FROM {$messages} m
                LEFT JOIN {$reads} r ON r.message_id = m.id AND r.user_id = %d
                WHERE m.conversation_id = %d AND m.deleted_at IS NULL AND m.sender_user_id <> %d AND r.message_id IS NULL",
                $user_id,
                $conversation_id,
                $user_id
            )
        );
        return $count;
    }

    /**
     * @param int $conversation_id
     * @param int $user_id
     */
    public static function mark_read($conversation_id, $user_id = 0)
    {
        global $wpdb;
        $user_id = $user_id ?: get_current_user_id();
        $messages = Terranima_DB::table_messages();
        $reads = Terranima_DB::table_message_reads();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $ids = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT m.id FROM {$messages} m
                LEFT JOIN {$reads} r ON r.message_id = m.id AND r.user_id = %d
                WHERE m.conversation_id = %d AND m.deleted_at IS NULL AND r.message_id IS NULL",
                $user_id,
                $conversation_id
            )
        );

        $now = current_time('mysql');
        foreach ($ids as $mid) {
            $wpdb->replace(
                $reads,
                array(
                    'message_id' => (int) $mid,
                    'user_id'    => $user_id,
                    'read_at'    => $now,
                ),
                array('%d', '%d', '%s')
            );
        }
    }

    /**
     * @param int $conversation_id
     * @return bool
     */
    public static function current_user_can_access($conversation_id)
    {
        global $wpdb;
        $user = wp_get_current_user();
        if (!Terranima_Auth::user_can_access($user)) {
            return false;
        }
        $table = Terranima_DB::table_conversations();
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $conversation_id), ARRAY_A);
        if (!$row) {
            return false;
        }

        $tipo = Terranima_Auth::get_tipo($user);
        if ((string) $row['ambito'] === 'dogcafe') {
            $grupo = sanitize_key((string) $row['especialidad']);
            if ($grupo === '' || !class_exists('Terranima_Dogcafe')) {
                return false;
            }
            if ($tipo === Terranima_Roles::TIPO_PROFESIONAL || user_can($user, 'manage_options')) {
                return in_array($grupo, self::grupos_dogcafe_visibles($user), true);
            }
            return Terranima_Dogcafe::grupo_id_de_familia((int) $user->ID) === $grupo
                && Terranima_Dogcafe::familia_tiene_plan_grupal((int) $user->ID);
        }
        if ((string) $row['ambito'] === 'equipo') {
            if ($tipo !== Terranima_Roles::TIPO_PROFESIONAL) {
                return false;
            }
            $peer = isset($row['peer_user_id']) ? (int) $row['peer_user_id'] : 0;
            if ($peer > 0) {
                return false;
            }
            return Terranima_Asignaciones::profesional_is_assigned_to_familia((int) $user->ID, (int) $row['familia_user_id']);
        }

        if ($tipo === Terranima_Roles::TIPO_PROFESIONAL) {
            $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);
            if ($esp === '' || $esp !== (string) $row['especialidad']) {
                return false;
            }
            return Terranima_Asignaciones::profesional_is_assigned_to_familia((int) $user->ID, (int) $row['familia_user_id']);
        }

        return (int) $row['familia_user_id'] === (int) $user->ID;
    }

    /**
     * Familias disponibles para el profesional actual (solo las asignadas).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function list_familias()
    {
        $current = wp_get_current_user();
        $allowed = array();
        if (Terranima_Auth::get_tipo($current) === Terranima_Roles::TIPO_PROFESIONAL) {
            $allowed = Terranima_Asignaciones::familia_ids_for_profesional($current);
            if (empty($allowed)) {
                return array();
            }
        }

        $users = get_users(
            array(
                'role'   => Terranima_Roles::ROLE_FAMILIA,
                'number' => 100,
                'orderby'=> 'display_name',
                'order'  => 'ASC',
                'include'=> $allowed ? $allowed : array(),
            )
        );

        // get_users con include vacío devolvería todos; ya cortamos arriba si no hay allowed.
        $out = array();
        foreach ($users as $u) {
            $fid = (int) $u->ID;
            if ($allowed && !in_array($fid, $allowed, true)) {
                continue;
            }
            $dogcafe_id = class_exists('Terranima_Dogcafe') ? Terranima_Dogcafe::grupo_id_de_familia($fid) : '';
            $dogcafe = ($dogcafe_id !== '' && class_exists('Terranima_Dogcafe')) ? Terranima_Dogcafe::grupo($dogcafe_id) : null;
            $out[] = array(
                'id'                 => $fid,
                'nombre'             => (string) get_user_meta($fid, Terranima_Roles::META_NOMBRE_FAMILIA, true) ?: Terranima_Auth::get_display_name($u),
                'tutor'              => Terranima_Auth::get_display_name($u),
                'email'              => $u->user_email,
                'direccion'          => (string) get_user_meta($fid, Terranima_Roles::META_DIRECCION, true),
                'numeroSocio'        => (string) get_user_meta($fid, Terranima_Roles::META_NUMERO_SOCIO, true),
                'animales'           => Terranima_Animales::query_for_familia($fid),
                'equipo'             => Terranima_Asignaciones::get_equipo($fid),
                'dogcafeGrupoId'     => $dogcafe_id,
                'dogcafeGrupoNombre' => $dogcafe ? $dogcafe['nombre'] : '',
            );
        }
        return $out;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function list_profesionales()
    {
        $users = get_users(
            array(
                'role__in' => Terranima_Roles::roles_profesional(),
                'number'   => 50,
                'orderby'  => 'display_name',
                'order'    => 'ASC',
            )
        );

        $out = array();
        foreach ($users as $u) {
            $slug = (string) get_user_meta($u->ID, Terranima_Roles::META_ESPECIALIDAD, true);
            if ($slug === 'terapia_familiar') {
                continue;
            }
            $out[] = array(
                'id'               => (int) $u->ID,
                'nombre'           => Terranima_Auth::get_display_name($u),
                'especialidad'     => Terranima_Auth::especialidad_label($slug) ?: $slug,
                'especialidadSlug' => $slug,
            );
        }
        return $out;
    }
}
