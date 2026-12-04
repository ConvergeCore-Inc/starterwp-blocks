<?php
/**
 * Plugin updates from GitHub Releases.
 *
 * WordPress asks the "update_plugins_github.com" filter for updates because the plugin's "Update URI" header points
 * at github.com. This file answers with the latest release of the repository: its tag is the version and its
 * starterwp-blocks.zip asset is the package. Releases are built by .github/workflows/release.yml.
 */

defined('ABSPATH') || exit;

const SWP_BLOCKS_REPO = 'ConvergeCore-Inc/starterwp-blocks';
const SWP_BLOCKS_RELEASE_CACHE = 'swp_blocks_latest_release';

/**
 * The latest release, or null when there is none or GitHub cannot be reached.
 *
 * @return array{version:string,package:string,url:string,notes:string,published:string}|null
 */
function swp_blocks_latest_release(): ?array
{
    $cached = get_site_transient(SWP_BLOCKS_RELEASE_CACHE);
    if (is_array($cached)) {
        return $cached ?: null; // an empty array records a failed lookup
    }
    $release = null;
    $response = wp_remote_get('https://api.github.com/repos/' . SWP_BLOCKS_REPO . '/releases/latest', [
        'timeout' => 10,
        'headers' => ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'],
    ]);
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $version = ltrim((string)($data['tag_name'] ?? ''), 'vV');
        $prefix = 'https://github.com/' . SWP_BLOCKS_REPO . '/releases/download/';
        $package = '';
        foreach ((array)($data['assets'] ?? []) as $asset) {
            $url = (string)($asset['browser_download_url'] ?? '');
            // Only the zip the release workflow builds: it has the right folder name and leaves out the tests.
            if (($asset['name'] ?? '') === 'starterwp-blocks.zip' && strpos($url, $prefix) === 0) {
                $package = $url;
            }
        }
        if ($package !== '' && preg_match('/^\d+(\.\d+){1,3}$/', $version) && empty($data['draft']) && empty($data['prerelease'])) {
            $release = [
                'version' => $version,
                'package' => $package,
                'url' => 'https://github.com/' . SWP_BLOCKS_REPO . '/releases/tag/' . rawurlencode((string)$data['tag_name']),
                'notes' => (string)($data['body'] ?? ''),
                'published' => (string)($data['published_at'] ?? ''),
            ];
        }
    }
    // GitHub allows 60 anonymous requests an hour per server address, so look at most every six hours,
    // and wait an hour before trying again after a failure.
    set_site_transient(SWP_BLOCKS_RELEASE_CACHE, $release ?? [], $release ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS);
    return $release;
}

add_filter('update_plugins_github.com', static function ($update, $plugin_data, $plugin_file) {
    // Every plugin whose Update URI is on github.com passes through this filter. Answer only for this one.
    if ($plugin_file !== plugin_basename(SWP_BLOCKS_FILE)) {
        return $update;
    }
    $release = swp_blocks_latest_release();
    if (!$release) {
        return $update;
    }
    return [
        'slug' => dirname(plugin_basename(SWP_BLOCKS_FILE)),
        'version' => $release['version'],
        'url' => $release['url'],
        'package' => $release['package'],
        'requires' => (string)($plugin_data['RequiresWP'] ?? ''),
        'requires_php' => (string)($plugin_data['RequiresPHP'] ?? ''),
    ];
}, 10, 3);

// The "View details" window on the Plugins and Updates screens.
add_filter('plugins_api', static function ($result, $action, $args) {
    if ($action !== 'plugin_information' || ($args->slug ?? '') !== dirname(plugin_basename(SWP_BLOCKS_FILE))) {
        return $result;
    }
    $release = swp_blocks_latest_release();
    if (!$release) {
        return $result;
    }
    $plugin = get_plugin_data(SWP_BLOCKS_FILE, false, false);
    return (object)[
        'name' => $plugin['Name'],
        'slug' => $args->slug,
        'version' => $release['version'],
        'author' => esc_html($plugin['Author']),
        'homepage' => 'https://github.com/' . SWP_BLOCKS_REPO,
        'requires' => $plugin['RequiresWP'],
        'requires_php' => $plugin['RequiresPHP'],
        'last_updated' => $release['published'],
        'download_link' => $release['package'],
        'sections' => [
            'description' => esc_html($plugin['Description']),
            'changelog' => $release['notes'] !== '' ? wpautop(esc_html($release['notes'])) : esc_html__('See the release page on GitHub.', 'starterwp-blocks'),
        ],
    ];
}, 10, 3);

// Look again straight after an update, and when someone presses "Check again" on the Updates screen.
add_action('upgrader_process_complete', static function (): void {
    delete_site_transient(SWP_BLOCKS_RELEASE_CACHE);
});
add_action('load-update-core.php', static function (): void {
    if (!empty($_GET['force-check'])) { // phpcs:ignore WordPress.Security.NonceVerification -- only clears a cache
        delete_site_transient(SWP_BLOCKS_RELEASE_CACHE);
    }
});
