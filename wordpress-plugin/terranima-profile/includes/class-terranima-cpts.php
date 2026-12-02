<?php
/**
 * Custom Post Types de Terranima.
 *
 * @package Terranima_Profile
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Terranima_CPTs
{
    public const ANIMAL = 'terranima_animal';
    public const CITA = 'terranima_cita';
    public const PLAN = 'terranima_plan';
    public const DOCUMENTO = 'terranima_documento';
    /** Máx. 20 caracteres (límite WP de post_type). */
    public const DOGCAFE_SESION = 'terranima_dc_sesion';

    public static function register()
    {
        self::register_animal();
        self::register_cita();
        self::register_plan();
        self::register_documento();
        self::register_dogcafe_sesion();
    }

    private static function register_animal()
    {
        register_post_type(
            self::ANIMAL,
            array(
                'labels' => array(
                    'name'          => __('Animales', 'terranima-profile'),
                    'singular_name' => __('Animal', 'terranima-profile'),
                    'add_new_item'  => __('Añadir animal', 'terranima-profile'),
                    'edit_item'     => __('Editar animal', 'terranima-profile'),
                    'search_items'  => __('Buscar animales', 'terranima-profile'),
                    'not_found'     => __('No se encontraron animales', 'terranima-profile'),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'terranima',
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'supports'            => array('title', 'thumbnail', 'author'),
                'capabilities'        => self::admin_only_capabilities(),
                'map_meta_cap'        => false,
                'menu_icon'           => 'dashicons-pets',
            )
        );
    }

    private static function register_cita()
    {
        register_post_type(
            self::CITA,
            array(
                'labels' => array(
                    'name'          => __('Citas', 'terranima-profile'),
                    'singular_name' => __('Cita', 'terranima-profile'),
                    'add_new_item'  => __('Añadir cita', 'terranima-profile'),
                    'edit_item'     => __('Editar cita', 'terranima-profile'),
                    'search_items'  => __('Buscar citas', 'terranima-profile'),
                    'not_found'     => __('No se encontraron citas', 'terranima-profile'),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'terranima',
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'supports'            => array('title', 'editor', 'author'),
                'capabilities'        => self::admin_only_capabilities(),
                'map_meta_cap'        => false,
            )
        );
    }

    private static function register_plan()
    {
        register_post_type(
            self::PLAN,
            array(
                'labels' => array(
                    'name'          => __('Planes y bonos', 'terranima-profile'),
                    'singular_name' => __('Plan / bono', 'terranima-profile'),
                    'add_new_item'  => __('Añadir plan o bono', 'terranima-profile'),
                    'edit_item'     => __('Editar plan o bono', 'terranima-profile'),
                    'search_items'  => __('Buscar planes', 'terranima-profile'),
                    'not_found'     => __('No se encontraron planes', 'terranima-profile'),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'terranima',
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'supports'            => array('title', 'editor', 'author'),
                'capabilities'        => self::admin_only_capabilities(),
                'map_meta_cap'        => false,
            )
        );
    }

    private static function register_documento()
    {
        register_post_type(
            self::DOCUMENTO,
            array(
                'labels' => array(
                    'name'          => __('Documentos', 'terranima-profile'),
                    'singular_name' => __('Documento', 'terranima-profile'),
                    'add_new_item'  => __('Añadir documento', 'terranima-profile'),
                    'edit_item'     => __('Editar documento', 'terranima-profile'),
                    'search_items'  => __('Buscar documentos', 'terranima-profile'),
                    'not_found'     => __('No se encontraron documentos', 'terranima-profile'),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'terranima',
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'supports'            => array('title', 'author'),
                'capabilities'        => self::admin_only_capabilities(),
                'map_meta_cap'        => false,
            )
        );
    }

    private static function register_dogcafe_sesion()
    {
        register_post_type(
            self::DOGCAFE_SESION,
            array(
                'labels' => array(
                    'name'          => __('Dog Café', 'terranima-profile'),
                    'singular_name' => __('Sesión Dog Café', 'terranima-profile'),
                    'add_new_item'  => __('Añadir sesión Dog Café', 'terranima-profile'),
                    'edit_item'     => __('Editar sesión Dog Café', 'terranima-profile'),
                    'search_items'  => __('Buscar sesiones Dog Café', 'terranima-profile'),
                    'not_found'     => __('No se encontraron sesiones', 'terranima-profile'),
                ),
                'public'              => false,
                'show_ui'             => true,
                'show_in_menu'        => 'terranima',
                'show_in_rest'        => false,
                'exclude_from_search' => true,
                'publicly_queryable'  => false,
                'has_archive'         => false,
                'hierarchical'        => false,
                'supports'            => array('title'),
                'capabilities'        => self::admin_only_capabilities(),
                'map_meta_cap'        => false,
            )
        );
    }

    /**
     * Citas, documentos y fichas no heredan edit_posts.
     * Así un Editor+Educador puede editar la web sin ver datos de familias en wp-admin.
     *
     * No usar map_meta_cap true aquí: WordPress registraría manage_options
     * como alias de delete_post y rompería el login de wp-admin con WP_DEBUG.
     *
     * @return array<string, string>
     */
    private static function admin_only_capabilities()
    {
        $cap = 'manage_options';
        return array(
            'edit_post'              => $cap,
            'read_post'              => $cap,
            'delete_post'            => $cap,
            'edit_posts'             => $cap,
            'edit_others_posts'      => $cap,
            'edit_published_posts'   => $cap,
            'edit_private_posts'     => $cap,
            'publish_posts'          => $cap,
            'read_private_posts'     => $cap,
            'delete_posts'           => $cap,
            'delete_others_posts'    => $cap,
            'delete_published_posts' => $cap,
            'delete_private_posts'   => $cap,
            'create_posts'           => $cap,
        );
    }

    /**
     * Menú admin padre para agrupar CPTs.
     */
    public static function register_admin_menu()
    {
        add_menu_page(
            __('Terranima', 'terranima-profile'),
            __('Terranima', 'terranima-profile'),
            'manage_options',
            'terranima',
            '__return_null',
            'dashicons-heart',
            26
        );
    }

    /**
     * Evita el ítem vacío duplicado del menú padre.
     */
    public static function cleanup_admin_menu()
    {
        remove_submenu_page('terranima', 'terranima');
    }

    /**
     * Claves de post meta usadas por cada CPT (referencia del modelo).
     *
     * @return array<string, string[]>
     */
    public static function meta_keys()
    {
        return array(
            self::ANIMAL => array(
                'familia_user_id',
                'especie',
                'raza',
                'sexo',
                'fecha_nacimiento',
                'color',
                'peso',
                'notas_profesional',
                'notas_tutor',
            ),
            self::CITA => array(
                'fecha',
                'hora',
                'estado',
                'especialidad',
                'familia_user_id',
                'profesional_user_id',
                'animal_id',
                'solo_profesional',
                'creado_por',
                'plan_id',
                'cupo_consumido',
            ),
            self::PLAN => array(
                'tipo',
                'estado',
                'familia_user_id',
                'fecha_inicio',
                'fecha_fin',
                'sesiones_total',
                'sesiones_usadas',
                'servicio',
            ),
            self::DOGCAFE_SESION => array(
                'grupo_id',
                'fecha',
                'hora',
                'estado',
                'recordatorio_enviado',
            ),
        );
    }
}
