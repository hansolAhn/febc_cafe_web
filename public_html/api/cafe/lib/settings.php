<?php

function cafe_default_kiosk_settings()
{
    return array(
        'themeKey' => 'coffee',
        'heroImageUrl' => '/assets/coffee.jpg',
        'tagBarBackgroundColor' => '#d6975c',
        'tagMessageBackgroundColor' => '#b97843',
        'tagTextColor' => '#ffffff',
        'tagSearchButtonBackground' => 'rgba(255, 255, 255, 0.26)',
        'tagSearchButtonIconColor' => '#533514',
        'tagSearchButtonBorderColor' => 'rgba(255, 255, 255, 0.34)',
        'showBrandLogo' => false,
        'showBrandOverlay' => false,
        'showBrandShadow' => false,
    );
}

function cafe_bool_setting($value, $default)
{
    if (is_bool($value)) {
        return $value;
    }

    if (is_numeric($value)) {
        return (int)$value === 1;
    }

    if (is_string($value)) {
        $normalized = strtolower(trim($value));
        if (in_array($normalized, array('1', 'true', 'on', 'yes'), true)) {
            return true;
        }
        if (in_array($normalized, array('0', 'false', 'off', 'no'), true)) {
            return false;
        }
    }

    return $default;
}

function cafe_ensure_kiosk_settings_schema(PDO $pdo)
{
    $columns = array(
        'show_brand_logo' => '`show_brand_logo` TINYINT(1) NOT NULL DEFAULT 0 AFTER `tag_search_button_border_color`',
        'show_brand_overlay' => '`show_brand_overlay` TINYINT(1) NOT NULL DEFAULT 0 AFTER `show_brand_logo`',
        'show_brand_shadow' => '`show_brand_shadow` TINYINT(1) NOT NULL DEFAULT 0 AFTER `show_brand_overlay`',
    );

    foreach ($columns as $columnName => $definition) {
        $stmt = $pdo->prepare("SHOW COLUMNS FROM cafe_kiosk_settings LIKE ?");
        $stmt->execute(array($columnName));
        if (!$stmt->fetch()) {
            $pdo->exec("ALTER TABLE cafe_kiosk_settings ADD COLUMN " . $definition);
        }
    }
}

function cafe_normalize_kiosk_settings($row)
{
    $defaults = cafe_default_kiosk_settings();

    if (!$row) {
        return $defaults;
    }

    return array(
        'themeKey' => $row['theme_key'] ?: $defaults['themeKey'],
        'heroImageUrl' => $row['hero_image_url'] ?: $defaults['heroImageUrl'],
        'tagBarBackgroundColor' => $row['tag_bar_background_color'] ?: $defaults['tagBarBackgroundColor'],
        'tagMessageBackgroundColor' => $row['tag_message_background_color'] ?: $defaults['tagMessageBackgroundColor'],
        'tagTextColor' => $row['tag_text_color'] ?: $defaults['tagTextColor'],
        'tagSearchButtonBackground' => $row['tag_search_button_background'] ?: $defaults['tagSearchButtonBackground'],
        'tagSearchButtonIconColor' => $row['tag_search_button_icon_color'] ?: $defaults['tagSearchButtonIconColor'],
        'tagSearchButtonBorderColor' => $row['tag_search_button_border_color'] ?: $defaults['tagSearchButtonBorderColor'],
        'showBrandLogo' => cafe_bool_setting(isset($row['show_brand_logo']) ? $row['show_brand_logo'] : null, $defaults['showBrandLogo']),
        'showBrandOverlay' => cafe_bool_setting(isset($row['show_brand_overlay']) ? $row['show_brand_overlay'] : null, $defaults['showBrandOverlay']),
        'showBrandShadow' => cafe_bool_setting(isset($row['show_brand_shadow']) ? $row['show_brand_shadow'] : null, $defaults['showBrandShadow']),
    );
}

function cafe_get_kiosk_settings(PDO $pdo)
{
    cafe_ensure_kiosk_settings_schema($pdo);

    $stmt = $pdo->query("
        SELECT
            theme_key,
            hero_image_url,
            tag_bar_background_color,
            tag_message_background_color,
            tag_text_color,
            tag_search_button_background,
            tag_search_button_icon_color,
            tag_search_button_border_color,
            show_brand_logo,
            show_brand_overlay,
            show_brand_shadow
        FROM cafe_kiosk_settings
        WHERE id = 1
        LIMIT 1
    ");

    return cafe_normalize_kiosk_settings($stmt->fetch());
}

function cafe_pick_setting($params, $key)
{
    $defaults = cafe_default_kiosk_settings();
    $value = isset($params[$key]) ? cafe_trim($params[$key]) : '';

    return $value !== '' ? $value : $defaults[$key];
}

function cafe_save_kiosk_settings(PDO $pdo, $params)
{
    cafe_ensure_kiosk_settings_schema($pdo);

    $defaults = cafe_default_kiosk_settings();
    $settings = array(
        'themeKey' => cafe_pick_setting($params, 'themeKey'),
        'heroImageUrl' => cafe_pick_setting($params, 'heroImageUrl'),
        'tagBarBackgroundColor' => cafe_pick_setting($params, 'tagBarBackgroundColor'),
        'tagMessageBackgroundColor' => cafe_pick_setting($params, 'tagMessageBackgroundColor'),
        'tagTextColor' => cafe_pick_setting($params, 'tagTextColor'),
        'tagSearchButtonBackground' => cafe_pick_setting($params, 'tagSearchButtonBackground'),
        'tagSearchButtonIconColor' => cafe_pick_setting($params, 'tagSearchButtonIconColor'),
        'tagSearchButtonBorderColor' => cafe_pick_setting($params, 'tagSearchButtonBorderColor'),
        'showBrandLogo' => cafe_bool_setting(isset($params['showBrandLogo']) ? $params['showBrandLogo'] : null, $defaults['showBrandLogo']),
        'showBrandOverlay' => cafe_bool_setting(isset($params['showBrandOverlay']) ? $params['showBrandOverlay'] : null, $defaults['showBrandOverlay']),
        'showBrandShadow' => cafe_bool_setting(isset($params['showBrandShadow']) ? $params['showBrandShadow'] : null, $defaults['showBrandShadow']),
    );

    $stmt = $pdo->prepare("
        INSERT INTO cafe_kiosk_settings (
            id,
            theme_key,
            hero_image_url,
            tag_bar_background_color,
            tag_message_background_color,
            tag_text_color,
            tag_search_button_background,
            tag_search_button_icon_color,
            tag_search_button_border_color,
            show_brand_logo,
            show_brand_overlay,
            show_brand_shadow
        ) VALUES (
            1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?
        )
        ON DUPLICATE KEY UPDATE
            theme_key = VALUES(theme_key),
            hero_image_url = VALUES(hero_image_url),
            tag_bar_background_color = VALUES(tag_bar_background_color),
            tag_message_background_color = VALUES(tag_message_background_color),
            tag_text_color = VALUES(tag_text_color),
            tag_search_button_background = VALUES(tag_search_button_background),
            tag_search_button_icon_color = VALUES(tag_search_button_icon_color),
            tag_search_button_border_color = VALUES(tag_search_button_border_color),
            show_brand_logo = VALUES(show_brand_logo),
            show_brand_overlay = VALUES(show_brand_overlay),
            show_brand_shadow = VALUES(show_brand_shadow),
            updated_at = CURRENT_TIMESTAMP
    ");

    $stmt->execute(array(
        $settings['themeKey'],
        $settings['heroImageUrl'],
        $settings['tagBarBackgroundColor'],
        $settings['tagMessageBackgroundColor'],
        $settings['tagTextColor'],
        $settings['tagSearchButtonBackground'],
        $settings['tagSearchButtonIconColor'],
        $settings['tagSearchButtonBorderColor'],
        $settings['showBrandLogo'] ? 1 : 0,
        $settings['showBrandOverlay'] ? 1 : 0,
        $settings['showBrandShadow'] ? 1 : 0,
    ));

    return $settings;
}
