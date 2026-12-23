<?php

namespace Deployer;

use Deployer\Utility\Httpie;
use RuntimeException;
use Throwable;

require_once 'recipe/common.php';
require_once __DIR__ . '/helpers/general.php';

// Deployer defaults for all platforms
set('writable_mode', 'skip');
set('allow_anonymous_stats', false);

/**
 * Read a variable from the real environment or, as a fallback, from the
 * project's .env file in the current working directory. Returns null when
 * the variable is not defined in either place. Follows dotenv semantics:
 * the last assignment wins, surrounding quotes are stripped and unquoted
 * values lose their inline comment.
 */
function key_env(string $name): ?string
{
    $value = getenv($name);
    if ($value !== false) {
        return $value;
    }

    $file = getcwd() . '/.env';
    if (!is_readable($file)) {
        return null;
    }
    $value = null;
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        if (!preg_match('/^\s*(?:export\s+)?' . preg_quote($name, '/') . '\s*=\s*(.*)$/', $line, $matches)) {
            continue;
        }
        $raw = trim($matches[1]);
        if ($raw !== '' && ($raw[0] === '"' || $raw[0] === "'")) {
            $closing = strpos($raw, $raw[0], 1);
            $value = $closing === false ? substr($raw, 1) : substr($raw, 1, $closing - 1);
        } else {
            // Everything from the first " #" on is an inline comment.
            $value = rtrim(preg_replace('/\s#.*$/', '', $raw));
        }
    }
    return $value;
}

// Lazy default: resolved on first get(), after deploy.php has fully loaded.
set('key_slack_webhook', fn () => key_env('KEY_SLACK_WEBHOOK') ?? '');
set('key_slack_title', fn () => get('application', 'Project'));
set('key_slack_text', 'Deploy of `{{target}}` to *{{alias}}* on `{{hostname}}`');

set('key_healthcheck_url', '');
set('key_healthcheck_expected_status', 200);
set('key_healthcheck_retries', 3);
set('key_healthcheck_pause', 5);
set('key_healthcheck_timeout', 30);
set('key_healthcheck_rollback', true);

function key_slack_notify(string $color, string $status): void
{
    $webhook = get('key_slack_webhook');
    if (empty($webhook)) {
        return;
    }
    // Reporting is best effort: a Slack problem may never abort the deploy.
    try {
        $payload = [
            'attachments' => [[
                'color' => $color,
                'title' => get('key_slack_title'),
                'text' => get('key_slack_text') . ' — ' . $status,
                'mrkdwn_in' => ['text'],
            ]],
        ];
        $httpStatus = Httpie::post($webhook)->jsonBody($payload)->nothrow()->send()->status();
        $problem = $httpStatus === 200 ? null : "HTTP $httpStatus";
    } catch (Throwable $exception) {
        $problem = $exception->getMessage();
    }
    if ($problem !== null) {
        warning(key_label("Slack notification not sent: $problem"));
    }
}

desc(key_label('Notify Slack that the deploy started'));
task('key:notify:start', function () {
    key_slack_notify('#cccccc', 'started');
});

desc(key_label('Notify Slack that the deploy succeeded'));
task('key:notify:success', function () {
    key_slack_notify('good', 'succeeded');
});

desc(key_label('Notify Slack that the deploy failed'));
task('key:notify:failure', function () {
    key_slack_notify('danger', 'failed');
});

/**
 * Normalise key_healthcheck_expected_status into a list of status codes:
 * a single status (200) or several ([200, 503]). Falls back to [200] so a
 * typo cannot silently disable the check.
 */
function key_healthcheck_expected_statuses(): array
{
    $configured = get('key_healthcheck_expected_status');
    $statuses = array_map('intval', is_array($configured) ? $configured : [$configured]);
    $statuses = array_values(array_filter($statuses, fn ($status) => $status > 0));

    return $statuses === [] ? [200] : $statuses;
}

/**
 * Restore the previous release after a failed healthcheck and describe the
 * outcome. Only deploy:release sets previous_release, so running key:healthcheck
 * by hand never changes what is live.
 */
function key_healthcheck_rollback(): string
{
    if (!get('key_healthcheck_rollback') || !has('previous_release')) {
        return 'the checked release is still live';
    }
    try {
        invoke('rollback');
        return 'rolled back to the previous release (database migrations are not reverted)';
    } catch (Throwable $exception) {
        return 'the rollback failed and the checked release is still live: ' . $exception->getMessage();
    }
}

desc(key_label('HTTP healthcheck against key_healthcheck_url; fails the deploy on mismatch'));
task('key:healthcheck', function () {
    $url = get('key_healthcheck_url');
    if (empty($url)) {
        return;
    }
    $expected = key_healthcheck_expected_statuses();
    $expectedLabel = count($expected) === 1
        ? "expected $expected[0]"
        : 'expected one of ' . implode(', ', $expected);
    $retries = max(1, (int) get('key_healthcheck_retries'));
    $pause = (int) get('key_healthcheck_pause');
    $timeout = max(1, (int) get('key_healthcheck_timeout'));

    /**
     * Retry a few times: right after the release switch php-fpm/opcache can
     * briefly serve errors, and one hiccup should not fail the whole deploy.
     */
    $status = 0;
    for ($attempt = 1; $attempt <= $retries; $attempt++) {
        $status = Httpie::get($url)->timeout($timeout)->nothrow()->send()->status();
        if (in_array($status, $expected, true)) {
            info(key_label("Healthcheck OK for $url: got $status"));
            return;
        }
        if ($attempt < $retries) {
            warning(key_label("Healthcheck attempt $attempt/$retries for $url got $status ($expectedLabel), retrying in {$pause}s"));
            sleep($pause);
        }
    }
    throw new RuntimeException("Healthcheck failed for $url after $retries attempt(s): $expectedLabel, got $status; " . key_healthcheck_rollback());
});

// After the lock: a deploy refused by the lock ends without a failure message.
after('deploy:lock', 'key:notify:start');
/**
 * Registration order matters: key:healthcheck runs before key:notify:success,
 * so a failed healthcheck fails the deploy before success reaches Slack.
 */
after('deploy:success', 'key:healthcheck');
after('deploy:success', 'key:notify:success');
/**
 * Registration order matters here too: Deployer aborts the remaining
 * deploy:failed chain as soon as one task fails, and deploy:unlock fails on
 * every unreachable host. Notifying Slack first guarantees the failure is
 * always reported, even when the deploy failed because the host was down.
 */
after('deploy:failed', 'key:notify:failure');
after('deploy:failed', 'deploy:unlock');
