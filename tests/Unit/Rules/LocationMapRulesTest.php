<?php

declare(strict_types=1);

use App\Rules\GoogleMapsEmbedUrl;
use Illuminate\Contracts\Validation\ValidationRule;

const LOCATION_MAP_EMBED = 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3989.2!2d109.17!3d2.01!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x0%3A0x0!2sPantai%20Temajuk!5e0!3m2!1sid!2sid!4v1700000000000!5m2!1sid!2sid';

function locationMapRuleRejects(ValidationRule $rule, mixed $value): bool
{
    $failed = false;
    $rule->validate('location_map', $value, function () use (&$failed): void {
        $failed = true;
    });

    return $failed;
}

describe('GoogleMapsEmbedUrl', function () {
    it('accepts a Google Maps embed URL', function (string $url) {
        expect(locationMapRuleRejects(new GoogleMapsEmbedUrl, $url))->toBeFalse();
    })->with([
        'real embed' => [LOCATION_MAP_EMBED],
        'short pb' => ['https://www.google.com/maps/embed?pb=!1m18'],
        'uppercase scheme and host' => ['HTTPS://WWW.GOOGLE.COM/maps/embed?pb=!1m18'],
        'encoded pb' => ['https://www.google.com/maps/embed?pb=%211m18'],
        'raw non-ASCII pb' => ["https://www.google.com/maps/embed?pb=!2sPantai\u{00A0}Témajuk"],
    ]);

    it('rejects anything other than a Google Maps embed URL', function (mixed $value) {
        expect(locationMapRuleRejects(new GoogleMapsEmbedUrl, $value))->toBeTrue();
    })->with([
        'share link' => ['https://maps.app.goo.gl/AbCdEf123'],
        'place link' => ['https://www.google.com/maps/place/Pantai+Temajuk'],
        'http' => ['http://www.google.com/maps/embed?pb=!1m18'],
        'host suffix' => ['https://www.google.com.evil.test/maps/embed?pb=!1m18'],
        'host prefix' => ['https://evilwww.google.com/maps/embed?pb=!1m18'],
        'bare google host' => ['https://google.com/maps/embed?pb=!1m18'],
        'maps subdomain' => ['https://maps.google.com/maps/embed?pb=!1m18'],
        'trailing dot host' => ['https://www.google.com./maps/embed?pb=!1m18'],
        'userinfo' => ['https://user:pass@www.google.com/maps/embed?pb=!1m18'],
        'empty userinfo' => ['https://@www.google.com/maps/embed?pb=!1m18'],
        'userinfo host swap' => ['https://www.google.com@evil.test/maps/embed?pb=!1m18'],
        'nonstandard port' => ['https://www.google.com:8443/maps/embed?pb=!1m18'],
        'explicit default port' => ['https://www.google.com:443/maps/embed?pb=!1m18'],
        'trailing slash path' => ['https://www.google.com/maps/embed/?pb=!1m18'],
        'longer path' => ['https://www.google.com/maps/embed/v1?pb=!1m18'],
        'uppercase path' => ['https://www.google.com/Maps/embed?pb=!1m18'],
        'dot segments' => ['https://www.google.com/maps/x/../embed?pb=!1m18'],
        'encoded path' => ['https://www.google.com/maps/%65mbed?pb=!1m18'],
        'no query' => ['https://www.google.com/maps/embed'],
        'empty query' => ['https://www.google.com/maps/embed?'],
        'empty pb' => ['https://www.google.com/maps/embed?pb='],
        'blank pb' => ['https://www.google.com/maps/embed?pb=%20'],
        'no-break space pb' => ['https://www.google.com/maps/embed?pb=%C2%A0'],
        'plus pb' => ['https://www.google.com/maps/embed?pb=+'],
        'pb without value' => ['https://www.google.com/maps/embed?pb'],
        'double pb' => ['https://www.google.com/maps/embed?pb=!1m18&pb=!2m3'],
        'extra parameter' => ['https://www.google.com/maps/embed?pb=!1m18&z=10'],
        'trailing ampersand' => ['https://www.google.com/maps/embed?pb=!1m18&'],
        'leading ampersand' => ['https://www.google.com/maps/embed?&pb=!1m18'],
        'array pb' => ['https://www.google.com/maps/embed?pb[]=!1m18'],
        'encoded key' => ['https://www.google.com/maps/embed?p%62=!1m18'],
        'malformed escape' => ['https://www.google.com/maps/embed?pb=%zz'],
        'invalid utf-8 escape' => ['https://www.google.com/maps/embed?pb=%FF'],
        'fragment' => ['https://www.google.com/maps/embed?pb=!1m18#x'],
        'empty fragment' => ['https://www.google.com/maps/embed?pb=!1m18#'],
        'backslashes' => ['https:\\\\www.google.com\\maps\\embed?pb=!1m18'],
        'inner tab' => ["https://www.google.com/maps/em\tbed?pb=!1m18"],
        'inner space' => ['https://www.google.com/maps/embed?pb=!1m18 !2m3'],
        'javascript' => ['javascript:alert(1)'],
        'data' => ['data:text/html,<script>alert(1)</script>'],
        'protocol relative' => ['//www.google.com/maps/embed?pb=!1m18'],
        'without protocol' => ['www.google.com/maps/embed?pb=!1m18'],
        'relative' => ['/maps/embed?pb=!1m18'],
        'iframe markup' => ['<iframe src="'.LOCATION_MAP_EMBED.'"></iframe>'],
        'non-string' => [['https://www.google.com/maps/embed?pb=!1m18']],
    ]);
});
