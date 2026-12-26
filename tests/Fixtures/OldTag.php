<?php

namespace Shree\AdminTables\Tests\Fixtures;

/** The Tag class our apps had before the package. The new one must give the same HTML. */
class OldTag
{
    /**
     * Returns a HTML Button Tag
     *
     * */
    public static function generateButton($data = [])
    {
        $html = '<button type="button"';
        if (array_key_exists('id', $data) and ($data['id'] != '')) {
            $html .= ' data-id="'.$data['id'].'"';
        }
        if (array_key_exists('value', $data)) {
            $html .= ' data-value="'.$data['value'].'"';
        }
        if (array_key_exists('action', $data)) {
            $html .= ' data-action="'.$data['action'].'"';
        }
        if (array_key_exists('data_attribute', $data) and ! empty($data['data_attribute'])) {
            $html .= $data['data_attribute'];
        }
        if (array_key_exists('class', $data) and ! empty($data['class'])) {
            $html .= ' class="btn btn-sm '.$data['class'].'"';
        } else {
            $html .= ' class="btn btn-sm"';
        }
        if (array_key_exists('title', $data) and ! empty($data['title'])) {
            $html .= ' title="'.$data['title'].'"';
        }

        $html .= '>';

        if (array_key_exists('icon', $data) and ! empty($data['icon'])) {
            $html .= '&nbsp;'.$data['icon'];
        }
        if (array_key_exists('title', $data) and ! empty($data['title'])) {
            $html .= '&nbsp;'.$data['title'];
        }
        $html .= '</button>';

        return $html;
    }

    public static function button($data = [])
    {
        return self::generateButton($data);
    }

    public static function a($data = [])
    {
        return self::generateHrefButton($data);
    }

    public static function spanFilled($data = [])
    {
        return self::generateBadge($data);
    }

    public static function img($data = [])
    {
        return self::generateImageTag($data);
    }

    /**
     * Returns a HTML Href Button Tag
     *
     * */
    public static function generateHrefButton($data = [])
    {
        $html = '<a';
        if (array_key_exists('target_blank', $data)) {
            if ($data['target_blank']) {
                $html .= " target='_blank'";
            }
        }
        if (array_key_exists('url', $data)) {
            if (! empty($data['url'])) {
                $html .= ' href="'.$data['url'].'"';
            }
        }
        if (array_key_exists('id', $data) and ($data['id'] != '')) {
            $html .= ' data-id="'.$data['id'].'"';
        }
        if (array_key_exists('value', $data) and ($data['value'] != '')) {
            $html .= ' data-value="'.$data['value'].'"';
        }
        if (array_key_exists('data_attribute', $data) and ! empty($data['data_attribute'])) {
            $html .= $data['data_attribute'];
        }
        if (array_key_exists('class', $data)) {
            if (! empty($data['class'])) {
                $html .= ' class="btn btn-sm bg-'.$data['class'].' bg-gradient text-white"';
            }
        } else {
            $html .= ' class="btn btn-sm bg-warning bg-gradient text-white"';
        }
        if (array_key_exists('title', $data)) {
            if (! empty($data['title'])) {
                $html .= ' title="'.$data['title'].'"';
            }
        }

        $html .= '>';

        if (array_key_exists('icon', $data)) {
            if (! empty($data['icon'])) {
                $html .= '&nbsp;'.$data['icon'];
            }
        }
        if (array_key_exists('title', $data)) {
            if (! empty($data['title'])) {
                $html .= '&nbsp;'.$data['title'];
            }
        }
        $html .= '</a>';

        return $html;
    }

    /**
     * Returns a HTML img Tag
     *
     * */
    public static function generateImageTag($data = [])
    {
        if (array_key_exists('size', $data)) {
            $size = $data['size'];
        } else {
            $size = 'original';
        }
        if (array_key_exists('alt', $data)) {
            $alt = $data['alt'];
        } else {
            $alt = 'original';
        }
        if (array_key_exists('url', $data)) {
            $url = $data['url'];
        } else {
            $url = '#';
        }

        switch ($size) {
            case 'original':
                $html = '<img src="'.$url.'" alt="'.$alt.'" class="img-original img-fluid">';
                break;
            case 'small':
                $html = '<img src="'.$url.'" alt="'.$alt.'" class="img-small img-fluid">';
                break;
            case 'medium':
                $html = '<img src="'.$url.'" alt="'.$alt.'" class="img-medium img-fluid">';
                break;
            default:
                $html = '-';
        }

        return $html;
    }

    /**
     * Returns a HTML Button Tag
     *
     * */
    public static function generateBadge($data = [])
    {
        $html = '<span ';

        if (array_key_exists('class', $data) and ! empty($data['class'])) {
            $html .= ' class="btn btn-sm text-'.$data['class'].'"';
        } else {
            $html .= ' class="btn btn-sm"';
        }

        $html .= '>';

        if (array_key_exists('name', $data) and ! empty($data['name'])) {
            $html .= '&nbsp;'.$data['name'];
        }
        $html .= '</span>';

        return $html;
    }

    public static function generateFilledBadge($data = [])
    {
        $html = '<span ';

        if (array_key_exists('class', $data) and ! empty($data['class'])) {
            $html .= ' class="badge bg-'.$data['class'].'"';
        } else {
            $html .= ' class="badge bg"';
        }

        $html .= '>';

        if (array_key_exists('name', $data) and ! empty($data['name'])) {
            $html .= '&nbsp;'.$data['name'];
        }
        $html .= '</span>';

        return $html;
    }

    public static function generateBadgeForFront($data = [])
    {
        $html = '<span ';

        if (array_key_exists('class', $data) and ! empty($data['class'])) {
            $html .= ' class="badge rounded-xl bg-'.$data['class'].'"';
        } else {
            $html .= ' class="badge rounded-xl"';
        }

        $html .= '>';

        if (array_key_exists('name', $data) and ! empty($data['name'])) {
            $html .= $data['name'];
        }
        $html .= '</span>';

        return $html;
    }
}
