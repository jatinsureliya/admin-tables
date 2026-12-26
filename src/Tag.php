<?php

namespace Shree\AdminTables;

use Illuminate\Contracts\Support\Htmlable;

/**
 * Buttons, links, badges and images for a table cell or a page. Everything given is shown as text, never as HTML, except
 * `icon` and a `data_attribute` written as one string: write those in the code, and never fill them with what people typed.
 * For HTML in a `name` or `title`, pass new HtmlString('...').
 *
 * An app can extend this class and replace a method. So the methods have no return types, and call each other by static::.
 */
class Tag
{
    protected const BUTTON_SIZE = 'btn-sm';

    /** Links to anything else, such as "javascript:", get no href. */
    protected const LINK_SCHEMES = ['http', 'https', 'mailto', 'tel'];

    /**
     * A <button>. Keys: title, icon, class ('btn-danger btnReject'), id, value and action (as data-id, data-value and
     * data-action), data_attribute.
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateButton($data = [])
    {
        return '<button type="button"'
            .(($data['id'] ?? '') != '' ? self::attribute('data-id', $data['id']) : '')
            .(array_key_exists('value', $data) ? self::attribute('data-value', $data['value']) : '')
            .(array_key_exists('action', $data) ? self::attribute('data-action', $data['action']) : '')
            .self::dataAttributes($data)
            .self::attribute('class', 'btn '.static::BUTTON_SIZE.(empty($data['class']) ? '' : ' '.$data['class']))
            .(empty($data['title']) ? '' : self::attribute('title', $data['title']))
            .'>'.self::iconAndTitle($data).'</button>';
    }

    /**
     * A link that looks like a button. Keys: url, title, icon, class (only the colour: 'primary'), target_blank, id, value,
     * data_attribute.
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateHrefButton($data = [])
    {
        $color = array_key_exists('class', $data) ? $data['class'] : 'warning';

        return '<a'
            .(empty($data['target_blank']) ? '' : " target='_blank'")
            .self::href($data['url'] ?? '')
            .(($data['id'] ?? '') != '' ? self::attribute('data-id', $data['id']) : '')
            .(($data['value'] ?? '') != '' ? self::attribute('data-value', $data['value']) : '')
            .self::dataAttributes($data)
            .(empty($color) ? '' : self::attribute('class', 'btn '.static::BUTTON_SIZE.' bg-'.$color.' bg-gradient text-white'))
            .(empty($data['title']) ? '' : self::attribute('title', $data['title']))
            .'>'.self::iconAndTitle($data).'</a>';
    }

    /**
     * An image. Keys: url, alt, size ('original', 'small' or 'medium'), style.
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateImageTag($data = [])
    {
        $size = $data['size'] ?? 'original';

        if (! in_array($size, ['original', 'small', 'medium'], true)) {
            return '-';
        }

        return '<img'.self::attribute('src', $data['url'] ?? '#').self::attribute('alt', $data['alt'] ?? 'original').' class="img-'.$size.' img-fluid"'.(empty($data['style']) ? '' : self::attribute('style', $data['style'])).'>';
    }

    /**
     * Coloured text. Keys: name, class ('success').
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateBadge($data = [])
    {
        return self::span('btn btn-sm'.(empty($data['class']) ? '' : ' text-'.$data['class']), $data, '&nbsp;');
    }

    /**
     * A filled badge. Keys: name, class ('success'). It takes a row of a model's list as it is: $order->getStatus().
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateFilledBadge($data = [])
    {
        return self::span(empty($data['class']) ? 'badge bg' : 'badge bg-'.$data['class'], $data, '&nbsp;');
    }

    /**
     * A filled badge with round ends. Keys: name, class ('success').
     *
     * @param  array<string, mixed>  $data
     */
    public static function generateBadgeForFront($data = [])
    {
        return self::span('badge rounded-xl'.(empty($data['class']) ? '' : ' bg-'.$data['class']), $data);
    }

    /** @param  array<string, mixed>  $data */
    public static function button($data = [])
    {
        return static::generateButton($data);
    }

    /** @param  array<string, mixed>  $data */
    public static function a($data = [])
    {
        return static::generateHrefButton($data);
    }

    /** @param  array<string, mixed>  $data */
    public static function link($data = [])
    {
        return static::generateHrefButton($data);
    }

    /** @param  array<string, mixed>  $data */
    public static function badge($data = [])
    {
        return static::generateFilledBadge($data);
    }

    /** @param  array<string, mixed>  $data */
    public static function spanFilled($data = [])
    {
        return static::generateBadge($data);
    }

    /** @param  array<string, mixed>  $data */
    public static function img($data = [])
    {
        return static::generateImageTag($data);
    }

    /** An icon from its class, such as 'fas fa-edit'. Anything else, such as '<svg>...</svg>' or '&times;', goes in as it is. */
    public static function icon($icon = '')
    {
        $icon = $icon instanceof Htmlable ? $icon->toHtml() : (string) $icon;

        // Every icon font writes its classes with a hyphen: fa-edit, bi-pencil, ti-edit.
        return preg_match('/^(?=.*-)[\w-]+(\s+[\w-]+)*$/D', $icon) ? '<i class="'.$icon.'"></i>' : $icon;
    }

    /** Text for a page. An entity such as &nbsp; stays one. */
    private static function text(mixed $value): string
    {
        return e($value, false);
    }

    private static function attribute(string $name, mixed $value): string
    {
        return ' '.$name.'="'.e($value instanceof Htmlable ? strip_tags($value->toHtml()) : $value, false).'"';
    }

    private static function href(mixed $url): string
    {
        // As the browser reads it: it decodes entities, and skips spaces and line breaks inside "java script:".
        $url = html_entity_decode((string) $url, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $plain = preg_replace('/[\x00-\x20]+/', '', $url);

        if ($plain === '') {
            return '';
        }
        if (preg_match('/^([^\/?#:]*):/', $plain, $scheme) && ! in_array(strtolower($scheme[1]), static::LINK_SCHEMES, true)) {
            return '';
        }

        return ' href="'.e($url).'"';
    }

    /** @param  array<string, mixed>  $data */
    private static function dataAttributes(array $data): string
    {
        $attributes = $data['data_attribute'] ?? '';

        if (! is_array($attributes)) {
            return (string) $attributes;
        }

        return implode('', array_map(fn ($name, $value) => self::attribute('data-'.$name, $value), array_keys($attributes), $attributes));
    }

    /** @param  array<string, mixed>  $data */
    private static function iconAndTitle(array $data): string
    {
        return (empty($data['icon']) ? '' : '&nbsp;'.static::icon($data['icon']))
            .(empty($data['title']) ? '' : '&nbsp;'.self::text($data['title']));
    }

    /** @param  array<string, mixed>  $data */
    private static function span(string $class, array $data, string $before = ''): string
    {
        return '<span '.self::attribute('class', $class).'>'.(empty($data['name']) ? '' : $before.self::text($data['name'])).'</span>';
    }
}
