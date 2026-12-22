<?php
/**
 * Configuración Terranima en el perfil de usuario de WordPress.
 * El rol de contenido (Editor, Administrador…) y el de Terranima son independientes.
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_User_Admin
{
    /** @var bool */
    private static $saving = false;

    public static function register_hooks()
    {
        add_action('show_user_profile', array(__CLASS__, 'render_fields'));
        add_action('edit_user_profile', array(__CLASS__, 'render_fields'));
        add_action('personal_options_update', array(__CLASS__, 'save_fields'));
        add_action('edit_user_profile_update', array(__CLASS__, 'save_fields'));
        add_action('set_user_role', array(__CLASS__, 'on_set_user_role'), 10, 2);
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_user_admin_assets'));
        add_filter('editable_roles', array(__CLASS__, 'filter_editable_roles'));
        add_filter('manage_users_columns', array(__CLASS__, 'users_column'));
        add_filter('manage_users_custom_column', array(__CLASS__, 'users_column_content'), 10, 3);
        add_filter('manage_users_sortable_columns', array(__CLASS__, 'users_sortable'));
        add_action('admin_notices', array(__CLASS__, 'dogcafe_admin_notices'));
    }

    /**
     * Listado admin: quién está en qué grupo Dog Café.
     */
    public static function register_dogcafe_roster_menu()
    {
        add_submenu_page(
            'terranima',
            __('Grupos Dog Café', 'terranima-profile'),
            __('Grupos Dog Café', 'terranima-profile'),
            'manage_options',
            'terranima-dogcafe',
            array(__CLASS__, 'render_dogcafe_roster')
        );
    }

    public static function render_dogcafe_roster()
    {
        if (!current_user_can('manage_options') || !class_exists('Terranima_Dogcafe')) {
            return;
        }
        Terranima_Dogcafe::maybe_upgrade();
        $grupos = Terranima_Dogcafe::grupos_con_ocupacion();
        echo '<div class="wrap"><h1>' . esc_html__('Grupos Dog Café', 'terranima-profile') . '</h1>';
        echo '<p>' . esc_html__('Asignación de familias a grupos de terapia grupal (máx. 15 por grupo). Sin control de asistencia.', 'terranima-profile') . '</p>';
        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Grupo', 'terranima-profile') . '</th>';
        echo '<th>' . esc_html__('Ocupación', 'terranima-profile') . '</th>';
        echo '<th>' . esc_html__('Familias', 'terranima-profile') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($grupos as $grupo) {
            $nombres = array();
            foreach ($grupo['familias'] as $f) {
                $nombres[] = $f['nombre'];
            }
            echo '<tr>';
            echo '<td><strong>' . esc_html($grupo['nombre']) . '</strong>';
            if (!empty($grupo['nota'])) {
                echo '<br><span style="color:#666;">' . esc_html($grupo['nota']) . '</span>';
            }
            echo '</td>';
            echo '<td>' . esc_html($grupo['ocupacionLabel']) . '</td>';
            echo '<td>' . ($nombres ? esc_html(implode(', ', $nombres)) : '—') . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }

    public static function dogcafe_admin_notices()
    {
        $key = 'terranima_dogcafe_err_' . get_current_user_id();
        $msg = get_transient($key);
        if (!is_string($msg) || $msg === '') {
            return;
        }
        delete_transient($key);
        echo '<div class="notice notice-error is-dismissible"><p>' . esc_html($msg) . '</p></div>';
    }

    /**
     * @param string $hook
     */
    public static function enqueue_user_admin_assets($hook)
    {
        if ($hook !== 'user-edit.php' && $hook !== 'profile.php' && $hook !== 'user-new.php') {
            return;
        }
        if (!current_user_can('promote_users')) {
            return;
        }

        wp_enqueue_script('jquery');
        $js = <<<'JS'
(function () {
  function syncFamiliaFields() {
    var status = document.getElementById('terranima_status');
    if (!status) return;
    var isFamilia = status.value === 'familia';
    document.querySelectorAll('.terranima-solo-familia').forEach(function (row) {
      row.style.display = isFamilia ? '' : 'none';
    });
  }
  document.addEventListener('DOMContentLoaded', function () {
    var status = document.getElementById('terranima_status');
    if (!status) return;
    status.addEventListener('change', syncFamiliaFields);
    syncFamiliaFields();
  });
})();
JS;
        wp_add_inline_script('jquery', $js);
    }

    /**
     * Oculta los roles Terranima del desplegable nativo de WordPress.
     * Ahí solo deben quedar Editor, Administrador, Cliente, etc.
     *
     * @param array<string, array<string, mixed>> $roles
     * @return array<string, array<string, mixed>>
     */
    public static function filter_editable_roles($roles)
    {
        foreach (Terranima_Roles::todos_los_roles() as $slug) {
            unset($roles[$slug]);
        }

        return $roles;
    }

    /**
     * set_role() de WP borra el resto de roles. Volvemos a poner el de Terranima
     * desde la meta, sin tocar Editor/Admin/Cliente.
     *
     * @param int    $user_id
     * @param string $role
     */
    public static function on_set_user_role($user_id, $role)
    {
        if (self::$saving) {
            return;
        }
        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        self::$saving = true;
        if (Terranima_Roles::es_rol_terranima($role)) {
            $status = Terranima_Roles::status_para_rol($role);
            if ($role === Terranima_Roles::ROLE_PROFESIONAL) {
                $esp = (string) get_user_meta($user_id, Terranima_Roles::META_ESPECIALIDAD, true);
                if ($esp === 'nutricion') {
                    $status = 'nutricionista';
                } elseif ($esp === 'psicologia') {
                    $status = 'psicologa';
                }
            }
            if ($status !== 'none') {
                self::apply_status($user, $status);
            }
        } else {
            $status = self::status_from_meta($user);
            if ($status !== 'none') {
                self::apply_status($user, $status);
            }
        }
        self::$saving = false;
    }

    /**
     * @param WP_User $user
     */
    public static function render_fields($user)
    {
        if (!current_user_can('promote_users') || !($user instanceof WP_User)) {
            return;
        }

        $status = self::current_status($user);
        $nombre_familia = (string) get_user_meta($user->ID, Terranima_Roles::META_NOMBRE_FAMILIA, true);
        $numero_socio = (string) get_user_meta($user->ID, Terranima_Roles::META_NUMERO_SOCIO, true);
        $direccion = (string) get_user_meta($user->ID, Terranima_Roles::META_DIRECCION, true);
        $activo_meta = get_user_meta($user->ID, Terranima_Roles::META_ACTIVO, true);
        $activo = !($activo_meta !== '' && $activo_meta !== false && (int) $activo_meta === 0);
        $servicios = class_exists('Terranima_Planes')
            ? Terranima_Planes::config_de_familia((int) $user->ID)
            : array(
                'plan' => false,
                'educacion' => 8,
                'bono_nutricion' => 4,
                'bono_nutricion_on' => false,
                'bono_desarrollo' => 6,
                'bono_desarrollo_on' => false,
            );
        $is_admin = in_array('administrator', (array) $user->roles, true);
        $asignados = array('educador' => 0, 'nutricionista' => 0, 'psicologa' => 0);
        if (class_exists('Terranima_Asignaciones') && $status === 'familia') {
            $asignados = Terranima_Asignaciones::ensure_for_familia((int) $user->ID, true);
        } elseif (class_exists('Terranima_Asignaciones')) {
            $asignados = Terranima_Asignaciones::get_ids((int) $user->ID);
        }
        $educadores = class_exists('Terranima_Asignaciones')
            ? Terranima_Asignaciones::list_activos_por_especialidad('educacion_canina')
            : array();
        $nutricionistas = class_exists('Terranima_Asignaciones')
            ? Terranima_Asignaciones::list_activos_por_especialidad('nutricion')
            : array();
        $psicologas = class_exists('Terranima_Asignaciones')
            ? Terranima_Asignaciones::list_activos_por_especialidad('psicologia')
            : array();
        $educadores = self::ensure_option_includes($educadores, (int) $asignados['educador']);
        $nutricionistas = self::ensure_option_includes($nutricionistas, (int) $asignados['nutricionista']);
        $psicologas = self::ensure_option_includes($psicologas, (int) $asignados['psicologa']);
        $dogcafe_grupos = class_exists('Terranima_Dogcafe') ? Terranima_Dogcafe::grupos() : array();
        $dogcafe_grupo = class_exists('Terranima_Dogcafe') ? Terranima_Dogcafe::grupo_id_de_familia((int) $user->ID) : '';
        $familia_display = ($status === 'familia') ? '' : 'display:none;';
        ?>
        <h2><?php esc_html_e('Terranima', 'terranima-profile'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th><label for="terranima_status"><?php esc_html_e('Rol Terranima', 'terranima-profile'); ?></label></th>
                <td>
                    <?php wp_nonce_field('terranima_user_admin', 'terranima_user_admin_nonce'); ?>
                    <select name="terranima_status" id="terranima_status">
                        <option value="none" <?php selected($status, 'none'); ?>><?php esc_html_e('Sin acceso (no usa Terranima)', 'terranima-profile'); ?></option>
                        <option value="familia" <?php selected($status, 'familia'); ?>><?php esc_html_e('Familia', 'terranima-profile'); ?></option>
                        <optgroup label="<?php echo esc_attr__('Profesional', 'terranima-profile'); ?>">
                            <option value="educador" <?php selected($status, 'educador'); ?>><?php esc_html_e('Educador', 'terranima-profile'); ?></option>
                            <option value="nutricionista" <?php selected($status, 'nutricionista'); ?>><?php esc_html_e('Nutricionista', 'terranima-profile'); ?></option>
                            <option value="psicologa" <?php selected($status, 'psicologa'); ?>><?php esc_html_e('Psicóloga', 'terranima-profile'); ?></option>
                        </optgroup>
                    </select>
                    <p class="description">
                        <?php esc_html_e('Independiente del rol de WordPress (arriba: Editor, Administrador, Cliente…). Puedes combinarlos: por ejemplo Editor + Educador, o Administrador + Familia.', 'terranima-profile'); ?>
                    </p>
                    <?php if ($is_admin && $status === 'none') : ?>
                        <p class="description" style="color:#996800;">
                            <?php esc_html_e('Esta cuenta es administradora de WordPress: entra por wp-admin, no por /profile. Para usar el portal, asígnale un rol Terranima (Familia, Educador, Nutricionista o Psicóloga).', 'terranima-profile'); ?>
                        </p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_nombre_familia"><?php esc_html_e('Nombre de familia', 'terranima-profile'); ?></label></th>
                <td>
                    <input type="text" class="regular-text" name="terranima_nombre_familia" id="terranima_nombre_familia" value="<?php echo esc_attr($nombre_familia); ?>" />
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_numero_socio"><?php esc_html_e('Número de socio', 'terranima-profile'); ?></label></th>
                <td>
                    <input type="text" class="regular-text" name="terranima_numero_socio" id="terranima_numero_socio" value="<?php echo esc_attr($numero_socio); ?>" />
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_direccion"><?php esc_html_e('Dirección', 'terranima-profile'); ?></label></th>
                <td>
                    <input type="text" class="regular-text" name="terranima_direccion" id="terranima_direccion" value="<?php echo esc_attr($direccion); ?>" />
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_educador_id"><?php esc_html_e('Educador asignado', 'terranima-profile'); ?></label></th>
                <td>
                    <select name="terranima_educador_id" id="terranima_educador_id">
                        <option value="0"><?php esc_html_e('— Auto (aleatorio si está vacío) —', 'terranima-profile'); ?></option>
                        <?php foreach ($educadores as $p) : ?>
                            <option value="<?php echo esc_attr((string) $p['id']); ?>" <?php selected($asignados['educador'], (int) $p['id']); ?>>
                                <?php echo esc_html($p['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($educadores)) : ?>
                        <p class="description" style="color:#996800;"><?php esc_html_e('No hay educadores activos. Crea uno con rol Terranima = Educador.', 'terranima-profile'); ?></p>
                    <?php else : ?>
                        <p class="description"><?php esc_html_e('Elige el educador de esta familia. Si dejas Auto y aún no hay uno, se asigna uno al azar al guardar.', 'terranima-profile'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_nutricionista_id"><?php esc_html_e('Nutricionista asignado', 'terranima-profile'); ?></label></th>
                <td>
                    <select name="terranima_nutricionista_id" id="terranima_nutricionista_id">
                        <option value="0"><?php esc_html_e('— Auto (aleatorio si está vacío) —', 'terranima-profile'); ?></option>
                        <?php foreach ($nutricionistas as $p) : ?>
                            <option value="<?php echo esc_attr((string) $p['id']); ?>" <?php selected($asignados['nutricionista'], (int) $p['id']); ?>>
                                <?php echo esc_html($p['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($nutricionistas)) : ?>
                        <p class="description" style="color:#996800;"><?php esc_html_e('No hay nutricionistas activos. Crea uno con rol Terranima = Nutricionista.', 'terranima-profile'); ?></p>
                    <?php else : ?>
                        <p class="description"><?php esc_html_e('Elige el nutricionista de esta familia. Si dejas Auto y aún no hay uno, se asigna uno al azar al guardar.', 'terranima-profile'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_psicologa_id"><?php esc_html_e('Psicóloga asignada', 'terranima-profile'); ?></label></th>
                <td>
                    <select name="terranima_psicologa_id" id="terranima_psicologa_id">
                        <option value="0"><?php esc_html_e('— Auto (aleatorio si está vacío) —', 'terranima-profile'); ?></option>
                        <?php foreach ($psicologas as $p) : ?>
                            <option value="<?php echo esc_attr((string) $p['id']); ?>" <?php selected($asignados['psicologa'], (int) $p['id']); ?>>
                                <?php echo esc_html($p['nombre']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (empty($psicologas)) : ?>
                        <p class="description" style="color:#996800;"><?php esc_html_e('No hay psicólogas activas. Crea una con rol Terranima = Psicóloga.', 'terranima-profile'); ?></p>
                    <?php else : ?>
                        <p class="description"><?php esc_html_e('Elige la psicóloga de esta familia. Si dejas Auto y aún no hay una, se asigna una al azar al guardar. Las citas individuales de psicología van con ella.', 'terranima-profile'); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><label for="terranima_dogcafe_grupo"><?php esc_html_e('Grupo de Dog Café', 'terranima-profile'); ?></label></th>
                <td>
                    <select name="terranima_dogcafe_grupo" id="terranima_dogcafe_grupo">
                        <option value=""><?php esc_html_e('— Sin grupo —', 'terranima-profile'); ?></option>
                        <?php foreach ($dogcafe_grupos as $grupo) : ?>
                            <option value="<?php echo esc_attr($grupo['id']); ?>" <?php selected($dogcafe_grupo, $grupo['id']); ?>>
                                <?php
                                $label = $grupo['nombre'];
                                if (!empty($grupo['nota'])) {
                                    $label .= ' · ' . $grupo['nota'];
                                }
                                echo esc_html($label);
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Máximo 15 familias por grupo. Se asigna tras la evaluación de educación canina. Vacío = pendiente de asignación.', 'terranima-profile'); ?></p>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><?php esc_html_e('Plan de Acompañamiento', 'terranima-profile'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="terranima_plan_acompanamiento" value="1" <?php checked(!empty($servicios['plan'])); ?> />
                        <?php esc_html_e('Activar el plan', 'terranima-profile'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Dura 12 meses desde el inicio. Mientras esté vigente, la familia accede a educación, nutrición y Dog Café. En el portal se muestra la fase del animal y la fecha de caducidad, no las sesiones pendientes.', 'terranima-profile'); ?></p>
                    <p>
                        <label for="terranima_plan_educacion"><?php esc_html_e('Estimación interna de educación canina', 'terranima-profile'); ?></label>
                        <select name="terranima_plan_educacion" id="terranima_plan_educacion">
                            <?php foreach (array(8, 10, 12, 15) as $pack) : ?>
                                <option value="<?php echo esc_attr((string) $pack); ?>" <?php selected((int) $servicios['educacion'], $pack); ?>>
                                    <?php echo esc_html(sprintf('%d sesiones (uso interno)', $pack)); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </p>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><?php esc_html_e('Bono de nutrición', 'terranima-profile'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="terranima_bono_nutricion" value="1" <?php checked(!empty($servicios['bono_nutricion_on'])); ?> />
                        <?php esc_html_e('Activar bono suelto', 'terranima-profile'); ?>
                    </label>
                    <p>
                        <input type="number" class="small-text" min="1" max="500" name="terranima_bono_nutricion_sesiones" value="<?php echo esc_attr((string) $servicios['bono_nutricion']); ?>" />
                        <?php esc_html_e('sesiones', 'terranima-profile'); ?>
                    </p>
                    <p class="description"><?php esc_html_e('Se usa cuando el plan no tiene sesiones de nutrición, o si la familia no tiene plan.', 'terranima-profile'); ?></p>
                </td>
            </tr>
            <tr class="terranima-solo-familia" style="<?php echo esc_attr($familia_display); ?>">
                <th><?php esc_html_e('Bono de grupos de desarrollo', 'terranima-profile'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="terranima_bono_desarrollo" value="1" <?php checked(!empty($servicios['bono_desarrollo_on'])); ?> />
                        <?php esc_html_e('Activar bono suelto', 'terranima-profile'); ?>
                    </label>
                    <p>
                        <input type="number" class="small-text" min="1" max="500" name="terranima_bono_desarrollo_sesiones" value="<?php echo esc_attr((string) $servicios['bono_desarrollo']); ?>" />
                        <?php esc_html_e('sesiones', 'terranima-profile'); ?>
                    </p>
                    <p class="description"><?php esc_html_e('Solo lo descuentan las citas de Grupo de desarrollo. No es el Dog Café.', 'terranima-profile'); ?></p>
                </td>
            </tr>
            <tr>
                <th><?php esc_html_e('Cuenta activa', 'terranima-profile'); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="terranima_activo" value="1" <?php checked($activo); ?> />
                        <?php esc_html_e('Puede iniciar sesión en el área Terranima', 'terranima-profile'); ?>
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * Incluye al profesional ya asignado aunque ya no esté en la lista de activos.
     *
     * @param array<int, array{id: int, nombre: string}> $list
     * @param int                                        $current_id
     * @return array<int, array{id: int, nombre: string}>
     */
    private static function ensure_option_includes($list, $current_id)
    {
        $current_id = (int) $current_id;
        if ($current_id <= 0) {
            return $list;
        }
        foreach ($list as $item) {
            if ((int) $item['id'] === $current_id) {
                return $list;
            }
        }
        $user = get_userdata($current_id);
        if (!$user) {
            return $list;
        }
        array_unshift(
            $list,
            array(
                'id'     => $current_id,
                'nombre' => Terranima_Auth::get_display_name($user) . ' ' . __('(asignado)', 'terranima-profile'),
            )
        );
        return $list;
    }

    /**
     * @param int $user_id
     */
    public static function save_fields($user_id)
    {
        if (!current_user_can('promote_users')) {
            return;
        }
        if (!isset($_POST['terranima_user_admin_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['terranima_user_admin_nonce'])), 'terranima_user_admin')) {
            return;
        }
        if (!current_user_can('edit_user', $user_id)) {
            return;
        }

        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        $status = isset($_POST['terranima_status']) ? sanitize_key(wp_unslash($_POST['terranima_status'])) : 'none';
        if (!in_array($status, array('none', 'familia', 'cliente', 'educador', 'nutricionista', 'psicologa'), true)) {
            $status = 'none';
        }
        if ($status === 'cliente') {
            $status = 'familia';
        }

        self::$saving = true;
        self::apply_status($user, $status);
        self::$saving = false;

        update_user_meta($user_id, Terranima_Roles::META_NOMBRE_FAMILIA, isset($_POST['terranima_nombre_familia']) ? sanitize_text_field(wp_unslash($_POST['terranima_nombre_familia'])) : '');
        update_user_meta($user_id, Terranima_Roles::META_NUMERO_SOCIO, isset($_POST['terranima_numero_socio']) ? sanitize_text_field(wp_unslash($_POST['terranima_numero_socio'])) : '');
        update_user_meta($user_id, Terranima_Roles::META_DIRECCION, isset($_POST['terranima_direccion']) ? sanitize_text_field(wp_unslash($_POST['terranima_direccion'])) : '');
        update_user_meta($user_id, Terranima_Roles::META_ACTIVO, !empty($_POST['terranima_activo']) ? '1' : '0');

        if (class_exists('Terranima_Planes')) {
            $plan_on = $status === 'familia' && !empty($_POST['terranima_plan_acompanamiento']);
            $bono_nutri = ($status === 'familia' && !empty($_POST['terranima_bono_nutricion']))
                ? (int) wp_unslash($_POST['terranima_bono_nutricion_sesiones'])
                : 0;
            $bono_desarrollo = ($status === 'familia' && !empty($_POST['terranima_bono_desarrollo']))
                ? (int) wp_unslash($_POST['terranima_bono_desarrollo_sesiones'])
                : 0;
            Terranima_Planes::sync_for_familia(
                $user_id,
                array(
                    'plan'            => $plan_on,
                    'educacion'       => isset($_POST['terranima_plan_educacion']) ? (int) wp_unslash($_POST['terranima_plan_educacion']) : Terranima_Planes::DEFAULT_SESIONES,
                    'bono_nutricion'  => $bono_nutri,
                    'bono_desarrollo' => $bono_desarrollo,
                )
            );
        }

        if ($status === 'familia' && class_exists('Terranima_Asignaciones')) {
            $educador_posted = isset($_POST['terranima_educador_id']) ? (int) wp_unslash($_POST['terranima_educador_id']) : 0;
            $nutri_posted = isset($_POST['terranima_nutricionista_id']) ? (int) wp_unslash($_POST['terranima_nutricionista_id']) : 0;
            $psicologa_posted = isset($_POST['terranima_psicologa_id']) ? (int) wp_unslash($_POST['terranima_psicologa_id']) : 0;
            $current = Terranima_Asignaciones::get_ids($user_id);

            $educador = $educador_posted > 0 ? $educador_posted : $current['educador'];
            $nutri = $nutri_posted > 0 ? $nutri_posted : $current['nutricionista'];
            $psicologa = $psicologa_posted > 0 ? $psicologa_posted : $current['psicologa'];
            Terranima_Asignaciones::set_for_familia($user_id, $educador, $nutri, $psicologa);
            Terranima_Asignaciones::ensure_for_familia($user_id, true);
            if (class_exists('Terranima_Dogcafe')) {
                $grupo_posted = isset($_POST['terranima_dogcafe_grupo']) ? sanitize_key(wp_unslash($_POST['terranima_dogcafe_grupo'])) : '';
                $asignado = Terranima_Dogcafe::asignar_familia($user_id, $grupo_posted);
                if (is_wp_error($asignado)) {
                    set_transient(
                        'terranima_dogcafe_err_' . get_current_user_id(),
                        $asignado->get_error_message(),
                        45
                    );
                }
            }
        } elseif (class_exists('Terranima_Asignaciones')) {
            Terranima_Asignaciones::clear_for_familia($user_id);
            if (class_exists('Terranima_Dogcafe')) {
                Terranima_Dogcafe::asignar_familia($user_id, '');
            }
        }
    }

    /**
     * @param WP_User $user
     * @param string  $status none|familia|educador|nutricionista|psicologa
     */
    public static function apply_status($user, $status)
    {
        self::clear_terranima_roles($user);

        if ($status === 'educador' || $status === 'nutricionista' || $status === 'psicologa') {
            $user->add_role(Terranima_Roles::ROLE_PROFESIONAL);
            if ($status === 'educador') {
                $user->add_role(Terranima_Roles::ROLE_EDUCADOR);
            } elseif ($status === 'nutricionista') {
                $user->add_role(Terranima_Roles::ROLE_NUTRICIONISTA);
            } elseif ($status === 'psicologa') {
                $user->add_role(Terranima_Roles::ROLE_PSICOLOGA);
            }
            update_user_meta($user->ID, Terranima_Roles::META_TIPO, Terranima_Roles::TIPO_PROFESIONAL);
            $esp = Terranima_Roles::especialidad_para_status($status);
            update_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, $esp);
            if (class_exists('Terranima_Asignaciones')) {
                Terranima_Asignaciones::clear_for_familia((int) $user->ID);
            }
            self::ensure_wordpress_base_role($user);
            return;
        }

        if ($status === 'familia') {
            $user->add_role(Terranima_Roles::ROLE_FAMILIA);
            update_user_meta($user->ID, Terranima_Roles::META_TIPO, Terranima_Roles::TIPO_FAMILIA);
            delete_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD);
            self::ensure_wordpress_base_role($user);
            if (class_exists('Terranima_Asignaciones')) {
                Terranima_Asignaciones::ensure_for_familia((int) $user->ID, true);
            }
            return;
        }

        delete_user_meta($user->ID, Terranima_Roles::META_TIPO);
        delete_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD);
        if (class_exists('Terranima_Asignaciones')) {
            Terranima_Asignaciones::clear_for_familia((int) $user->ID);
        }
        self::ensure_wordpress_base_role($user);
    }

    /**
     * Si solo quedan roles Terranima (ocultos en el desplegable), deja Subscriber
     * para no vaciar el rol de WordPress.
     *
     * @param WP_User $user
     */
    private static function ensure_wordpress_base_role($user)
    {
        $restantes = array_diff((array) $user->roles, Terranima_Roles::todos_los_roles());
        if (empty($restantes)) {
            $user->add_role('subscriber');
        }
    }

    /**
     * @param WP_User $user
     */
    private static function clear_terranima_roles($user)
    {
        $user->remove_role(Terranima_Roles::ROLE_FAMILIA);
        foreach (Terranima_Roles::roles_profesional() as $role) {
            $user->remove_role($role);
        }
    }

    /**
     * @param WP_User $user
     * @return string none|familia|educador|nutricionista|psicologa
     */
    public static function status_from_meta($user)
    {
        $tipo = (int) get_user_meta($user->ID, Terranima_Roles::META_TIPO, true);
        $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);

        if ($tipo === Terranima_Roles::TIPO_FAMILIA) {
            return 'familia';
        }
        if ($tipo === Terranima_Roles::TIPO_PROFESIONAL) {
            if ($esp === 'nutricion') {
                return 'nutricionista';
            }
            if ($esp === 'psicologia') {
                return 'psicologa';
            }
            return 'educador';
        }
        return 'none';
    }

    /**
     * @param WP_User $user
     * @return string none|familia|educador|nutricionista|psicologa
     */
    public static function current_status($user)
    {
        $roles = (array) $user->roles;
        $esp = (string) get_user_meta($user->ID, Terranima_Roles::META_ESPECIALIDAD, true);

        if (in_array(Terranima_Roles::ROLE_PSICOLOGA, $roles, true)) {
            return 'psicologa';
        }
        if (in_array(Terranima_Roles::ROLE_NUTRICIONISTA, $roles, true)) {
            return 'nutricionista';
        }
        if (in_array(Terranima_Roles::ROLE_EDUCADOR, $roles, true)) {
            return 'educador';
        }
        if (in_array(Terranima_Roles::ROLE_PROFESIONAL, $roles, true)) {
            if ($esp === 'nutricion') {
                return 'nutricionista';
            }
            if ($esp === 'psicologia') {
                return 'psicologa';
            }
            return 'educador';
        }
        if (in_array(Terranima_Roles::ROLE_FAMILIA, $roles, true)) {
            return 'familia';
        }

        return self::status_from_meta($user);
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public static function users_column($columns)
    {
        $columns['terranima'] = __('Terranima', 'terranima-profile');
        return $columns;
    }

    /**
     * @param array<string, string> $columns
     * @return array<string, string>
     */
    public static function users_sortable($columns)
    {
        $columns['terranima'] = 'terranima';
        return $columns;
    }

    /**
     * @param string $output
     * @param string $column
     * @param int    $user_id
     * @return string
     */
    public static function users_column_content($output, $column, $user_id)
    {
        if ($column !== 'terranima') {
            return $output;
        }

        $user = get_userdata($user_id);
        if (!$user) {
            return '—';
        }

        $labels = array(
            'familia'       => __('Familia', 'terranima-profile'),
            'educador'      => __('Educador', 'terranima-profile'),
            'nutricionista' => __('Nutricionista', 'terranima-profile'),
            'psicologa'     => __('Psicóloga', 'terranima-profile'),
        );
        $status = self::current_status($user);
        if (isset($labels[$status])) {
            return esc_html($labels[$status]);
        }
        if (in_array('administrator', (array) $user->roles, true)) {
            return esc_html__('Admin (sin rol Terranima)', 'terranima-profile');
        }
        return '—';
    }
}
