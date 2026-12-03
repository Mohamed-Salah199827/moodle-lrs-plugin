<?php
namespace local_moodle_lrs_plugin;

use local_moodle_lrs_plugin\local\outbox;
use local_moodle_lrs_plugin\local\statement;
use local_moodle_lrs_plugin\local\transport;
use local_moodle_lrs_plugin\local\video;

defined('MOODLE_INTERNAL') || die();

/**
 * Tests pure rules without an outbound connection.
 *
 * @covers \local_moodle_lrs_plugin\local\statement
 * @covers \local_moodle_lrs_plugin\local\video
 * @covers \local_moodle_lrs_plugin\local\transport
 * @covers \local_moodle_lrs_plugin\local\outbox
 */
final class domain_test extends \basic_testcase {
    public function test_profile_formats(): void {
        self::assertTrue(statement::valid_identity('2000123456'));
        self::assertTrue(statement::valid_identity('4000123456'));
        self::assertFalse(statement::valid_identity('0000123456'));
        self::assertFalse(statement::valid_identity('Full name'));
        self::assertSame('التدريب & Learning more', statement::plain('<p>التدريب &amp; Learning</p><p>more</p>'));
        self::assertSame('PT1H01M05S', statement::duration(3665));
        self::assertSame('1970-01-01T00:00:00.000Z', statement::timestamp(0));
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            statement::uuid()
        );
    }

    public function test_video_uses_unique_covered_intervals_and_requires_ended(): void {
        $ranges = video::merge([[80000, 100000], [0, 35000], [20000, 69000], [5000, 25000]]);
        self::assertSame([[0, 69000], [80000, 100000]], $ranges);
        self::assertFalse(video::qualifies($ranges, 100000, true));
        $ranges = video::merge([...$ranges, [69000, 70000]]);
        self::assertFalse(video::qualifies($ranges, 100000, false));
        self::assertTrue(video::qualifies($ranges, 100000, true));
        self::assertFalse(video::qualifies([[99000, 100000]], 100000, true));
    }

    public function test_transport_allows_only_strict_acknowledgments(): void {
        $id = statement::uuid();
        self::assertTrue(transport::valid_endpoint('https://futurex.example.com/xapi/statements'));
        $invalid = [
            'http://futurex.example.com/xapi/statements',
            'https://127.0.0.1/xapi/statements',
            'https://user:pass@futurex.example.com/xapi/statements',
            'https://futurex.example.com/xapi/statements?test=1',
        ];
        foreach ($invalid as $url) {
            self::assertFalse(transport::valid_endpoint($url));
        }
        foreach (['127.0.0.1', '169.254.169.254', '192.168.0.1', '10.0.0.1', '::1', '100.64.1.1'] as $ip) {
            self::assertFalse(transport::public_address($ip), $ip);
        }
        self::assertSame(['sent', '', 0], transport::classify('PUT', $id, 204, true, ''));
        self::assertSame(['sent', '', 0], transport::classify('POST', $id, 200, true, json_encode([$id])));
        self::assertSame('failed', transport::classify('POST', $id, 200, true, '[]')[0]);
        self::assertSame('failed', transport::classify('PUT', $id, 409, true, 'details')[0]);
        self::assertSame('blocked', transport::classify('PUT', $id, 401, true, 'details')[0]);
        self::assertSame(['retry', 'http_429', 120], transport::classify('PUT', $id, 429, true, '{}', '120'));
        self::assertSame('retry', transport::classify('PUT', $id, 0, false, '')[0]);
        self::assertSame(600, outbox::retry_delay(2, 600, 300));
        self::assertNotSame(outbox::event_key(1, 'completed'), outbox::event_key(2, 'completed'));
    }
}
