<?php

namespace Shree\AdminTables\Tests;

use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use Shree\AdminTables\Tag;
use Shree\AdminTables\Tests\Fixtures\OldTag;

class TagTest extends TestCase
{
    /** @return array<string, array{string, array<string, mixed>}> */
    public static function ordinary(): array
    {
        $icon = '<i class="fas fa-eye"></i>';
        $button = ['id' => 5, 'value' => 'x', 'action' => 'block', 'class' => 'btnBlock btn-danger', 'icon' => $icon, 'title' => 'Block'];
        $link = ['url' => 'https://app.test/users/5?tab=1', 'id' => 5, 'value' => '', 'class' => 'primary', 'icon' => $icon, 'title' => 'Manage', 'target_blank' => true];
        $cases = [];

        foreach (['generateButton', 'button'] as $method) {
            $cases["$method: all"] = [$method, $button];
            $cases["$method: nothing"] = [$method, []];
            $cases["$method: empty"] = [$method, ['id' => '', 'value' => '', 'action' => '', 'class' => '', 'icon' => '', 'title' => '', 'data_attribute' => '']];
            $cases["$method: zero"] = [$method, ['id' => 0, 'value' => 0, 'action' => 0, 'title' => '0']];
            $cases["$method: null"] = [$method, ['id' => null, 'value' => null, 'class' => null, 'title' => null]];
            foreach (['&times;', '&nbsp;<i class="fa fa-x"></i>', ' <i class="fa fa-x"></i>', 'X', '+', '★'] as $icon) {
                $cases["$method: icon $icon"] = [$method, ['icon' => $icon]];
            }
            $cases["$method: data"] = [$method, ['data_attribute' => ' data-url="/x"', 'title' => 'Go &nbsp; &amp; on']];
        }
        foreach (['generateHrefButton', 'a'] as $method) {
            $cases["$method: all"] = [$method, $link];
            $cases["$method: nothing"] = [$method, []];
            $cases["$method: empty"] = [$method, ['url' => '', 'id' => '', 'value' => '', 'class' => '', 'icon' => '', 'title' => '', 'target_blank' => false]];
            $cases["$method: zero"] = [$method, ['url' => '/x', 'id' => 0, 'value' => 0, 'title' => 'Go', 'data_attribute' => ' data-a="1"']];
            foreach (['#', '/admin/x', 'users/5', '?page=2', 'mailto:a@b.test', 'tel:+911234', '//cdn.test/x', 'HTTP://app.test', 'a/b:c', '?at=10:30'] as $url) {
                $cases["$method: $url"] = [$method, ['url' => $url, 'title' => 'Go']];
            }
        }
        foreach (['generateImageTag', 'img'] as $method) {
            $cases["$method: nothing"] = [$method, []];
            foreach (['original', 'small', 'medium', 'huge'] as $size) {
                $cases["$method: $size"] = [$method, ['url' => 'https://app.test/a.jpg', 'alt' => 'Asha', 'size' => $size]];
            }
        }
        foreach (['generateBadge', 'spanFilled', 'generateFilledBadge', 'generateBadgeForFront'] as $method) {
            $cases["$method: a list's row"] = [$method, ['id' => 1, 'identifier' => 'paid', 'name' => 'Paid', 'class' => 'success']];
            $cases["$method: nothing"] = [$method, []];
            $cases["$method: empty"] = [$method, ['name' => '', 'class' => '']];
        }

        return $cases;
    }

    /** @param  array<string, mixed>  $data */
    #[DataProvider('ordinary')]
    public function test_it_gives_the_html_our_apps_know(string $method, array $data): void
    {
        $this->assertSame(OldTag::$method($data), Tag::$method($data));
    }

    public function test_what_people_type_is_shown_as_text(): void
    {
        $evil = '"><script>alert(1)</script>\'';
        $all = ['url' => '/x?q='.$evil, 'id' => $evil, 'value' => $evil, 'action' => $evil, 'class' => $evil, 'title' => $evil, 'name' => $evil, 'alt' => $evil, 'style' => $evil, 'data_attribute' => ['x' => $evil]];

        foreach (['generateButton', 'button', 'generateHrefButton', 'a', 'link', 'generateImageTag', 'img', 'generateBadge', 'spanFilled', 'generateFilledBadge', 'badge', 'generateBadgeForFront'] as $method) {
            $html = Tag::$method($all);
            $this->assertStringNotContainsString('<script', $html, $method);
            // Every quote of the text is an entity, so it cannot end an attribute: only the tag's own quotes are left.
            $this->assertStringNotContainsString('"><', str_replace('"></', '', $html), $method);
            $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $html, $method);
        }
    }

    /** @return array<string, array{string}> */
    public static function badLinks(): array
    {
        return array_map(fn (string $url) => [$url], [
            'plain' => 'javascript:alert(1)',
            'capitals' => 'JaVaScRiPt:alert(1)',
            'space in front' => " \n javascript:alert(1)",
            'line break inside' => "java\nscript:alert(1)",
            'tab before the colon' => "javascript\t:alert(1)",
            'control character' => "\x01javascript:alert(1)",
            'named entity' => 'javascript&colon;alert(1)',
            'number entity' => '&#106;avascript:alert(1)',
            'hex entity' => '&#x6A;avascript:alert(1)',
            'entity line break' => 'java&NewLine;script:alert(1)',
            'data' => 'data:text/html,<script>alert(1)</script>',
            'vbscript' => 'vbscript:x',
        ]);
    }

    #[DataProvider('badLinks')]
    public function test_a_link_that_would_run_code_goes_nowhere(string $url): void
    {
        $this->assertStringNotContainsString('href', Tag::link(['url' => $url, 'title' => 'Go']));
    }

    public function test_an_address_is_not_escaped_twice(): void
    {
        $this->assertStringContainsString('href="/x?a=1&amp;copy=2"', Tag::link(['url' => '/x?a=1&copy=2']));
        $this->assertStringContainsString('href="/x?a=1&amp;b=2"', Tag::link(['url' => '/x?a=1&amp;b=2']));
    }

    public function test_html_on_purpose(): void
    {
        $html = Tag::button(['title' => new HtmlString('<b>Go</b>'), 'icon' => new HtmlString('<svg></svg>')]);

        $this->assertStringContainsString('&nbsp;<svg></svg>&nbsp;<b>Go</b></button>', $html);
        $this->assertStringContainsString('title="Go"', $html);
        $this->assertStringContainsString('<b>Paid</b>', Tag::badge(['name' => new HtmlString('<b>Paid</b>')]));
    }

    public function test_the_short_ways(): void
    {
        $this->assertSame(Tag::link(['icon' => '<i class="fas fa-edit"></i>']), Tag::link(['icon' => 'fas fa-edit']));
        $this->assertSame('<i class="bi bi-x"></i>', Tag::icon('bi bi-x'));
        $this->assertSame('<i class="ti-edit"></i>', Tag::icon('ti-edit'));
        $this->assertSame(Tag::generateFilledBadge(['name' => 'Paid', 'class' => 'success']), Tag::badge(['name' => 'Paid', 'class' => 'success']));
        $this->assertStringContainsString(' data-url="/x" data-row-id="5"', Tag::button(['data_attribute' => ['url' => '/x', 'row-id' => 5]]));
    }

    public function test_an_app_can_replace_a_method_without_types(): void
    {
        $tag = new class extends Tag
        {
            protected const BUTTON_SIZE = 'btn-xs';

            public static function generateFilledBadge($data = [])
            {
                return 'own '.$data['name'];
            }

            /** Some apps have methods with the names the package uses inside. */
            public static function text($first, $second)
            {
                return $first.$second;
            }

            public static function span($first, $second, $third, $fourth)
            {
                return 'span';
            }
        };

        $this->assertSame('own Paid', $tag::badge(['name' => 'Paid']));
        $this->assertStringContainsString('class="btn btn-xs"', $tag::button());
        $this->assertSame(Tag::generateBadge(['name' => 'Paid']), $tag::generateBadge(['name' => 'Paid']));
    }
}
