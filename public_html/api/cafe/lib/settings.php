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
    );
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
    );
}

function cafe_get_kiosk_settings(PDO $pdo)
{
    $stmt = $pdo->query("
        SELECT
            theme_key,
            hero_image_url,
            tag_bar_background_color,
            tag_message_background_color,
            tag_text_color,
            tag_search_button_background,
            tag_search_button_icon_color,
            tag_search_button_border_color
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
    $settings = array(
        'themeKey' => cafe_pick_setting($params, 'themeKey'),
        'heroImageUrl' => cafe_pick_setting($params, 'heroImageUrl'),
        'tagBarBackgroundColor' => cafe_pick_setting($params, 'tagBarBackgroundColor'),
        'tagMessageBackgroundColor' => cafe_pick_setting($params, 'tagMessageBackgroundColor'),
        'tagTextColor' => cafe_pick_setting($params, 'tagTextColor'),
        'tagSearchButtonBackground' => cafe_pick_setting($params, 'tagSearchButtonBackground'),
        'tagSearchButtonIconColor' => cafe_pick_setting($params, 'tagSearchButtonIconColor'),
        'tagSearchButtonBorderColor' => cafe_pick_setting($params, 'tagSearchButtonBorderColor'),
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
            tag_search_button_border_color
        ) VALUES (
            1, ?, ?, ?, ?, ?, ?, ?, ?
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
    ));

    return $settings;
}
