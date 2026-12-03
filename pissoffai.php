<?php
/**
 * Plugin Name:       pissoffAI - Block AI Scrapers
 * Plugin URI:        https://pissoffai.com
 * Description:       Opt your site out of AI training. Blocks known AI training crawlers, adds robots.txt, ai.txt and TDMRep opt-out rules, and stamps a "do not train" note inside your images.
 * Version:           0.3.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            pissoffAI
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       pissoffai
 */

if (!defined('ABSPATH')) {
	exit;
}

define('PISSOFFAI_VERSION', '0.3.2');
define('PISSOFFAI_URL', 'https://pissoffai.com');
define('PISSOFFAI_OPT', 'pissoffai');
define('PISSOFFAI_BATCH', 20);
define('PISSOFFAI_MAX_STAMP_BYTES', 64 * 1024 * 1024);

function pissoffai_opts() {
	return wp_parse_args(get_option(PISSOFFAI_OPT, array()), array(
		'key'     => '',
		'mode'    => 'training',
		'block'   => 1,
		'robots'  => 1,
		'meta'    => 1,
		'hidden'  => 0, // Opt-in: hidden text for robots stays off until the site owner turns it on.
		'owner'   => '',
		'stamp'   => 1,
		'shuffle' => 1,
	));
}

function pissoffai_data($file) {
	static $cache = array();
	if (!isset($cache[$file])) {
		$raw          = file_get_contents(__DIR__ . '/' . $file);
		$cache[$file] = $raw ? json_decode($raw, true) : array();
	}
	return $cache[$file];
}

function pissoffai_bots($mode) {
	return array_values(array_filter(pissoffai_data('bots.json'), function ($b) use ($mode) {
		return 'all' === $mode || 'training' === $b['kind'];
	}));
}

function pissoffai_request_path() {
	if (!isset($_SERVER['REQUEST_URI'])) {
		return '';
	}
	// Only compared against a few fixed paths, so plain text is enough.
	return (string) wp_parse_url(sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])), PHP_URL_PATH);
}

// 0. Sign: /ai.txt and /.well-known/tdmrep.json. Runs before the bot block so every bot can read the "no".
// Needs pretty permalinks (so the request reaches WordPress) and no real file with the same name.
add_action('init', function () {
	if (!pissoffai_opts()['robots'] || is_admin()) {
		return;
	}
	$path = pissoffai_request_path();
	if ('/ai.txt' === $path) {
		$type = 'text/plain; charset=utf-8';
		$body = "# pissoffAI: no AI training\nUser-Agent: *\nDisallow: /\n";
	} elseif ('/.well-known/tdmrep.json' === $path) {
		$type = 'application/json';
		$body = '[{"location":"/","tdm-reservation":1}]';
	} else {
		return;
	}
	status_header(200);
	header('Content-Type: ' . $type);
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: public, max-age=3600');
	echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed text, not HTML.
	exit;
}, -1);

// 1. Turn away known AI bots before WordPress builds the page. robots.txt stays readable.
add_action('init', function () {
	$o = pissoffai_opts();
	if (!$o['block'] || is_admin() || empty($_SERVER['HTTP_USER_AGENT'])) {
		return;
	}
	$path = pissoffai_request_path();
	if ('/robots.txt' === $path) {
		return;
	}
	$ua = strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])));
	foreach (pissoffai_bots($o['mode']) as $b) {
		if (!empty($b['ua']) && false !== strpos($ua, strtolower($b['ua']))) {
			status_header(403);
			nocache_headers();
			header('Content-Type: text/plain; charset=utf-8');
			echo 'Access denied for ' . esc_html($b['name']) . ". This site does not consent to AI training.\n";
			exit;
		}
	}
}, 0);

/**
 * True when a "User-agent: *" group already says "Disallow: /". Adding "Allow: /" there would open the site up.
 */
function pissoffai_blocks_everyone($txt) {
	$star  = false;
	$rules = false;
	foreach (preg_split('/\r\n|\r|\n/', (string) $txt) as $line) {
		$line = trim(preg_replace('/#.*$/', '', $line));
		if ('' === $line) {
			continue;
		}
		if (preg_match('/^user-agent\s*:\s*(.*)$/i', $line, $m)) {
			if ($rules) {
				$star  = false;
				$rules = false;
			}
			if ('*' === trim($m[1])) {
				$star = true;
			}
			continue;
		}
		$rules = true;
		if ($star && preg_match('/^disallow\s*:\s*\/\s*$/i', $line)) {
			return true;
		}
	}
	return false;
}

// 2. robots.txt rules (only works when there is no physical robots.txt file).
add_filter('robots_txt', function ($out, $public = true) {
	$o = pissoffai_opts();
	if (!$o['robots']) {
		return $out;
	}
	// Content-Signal goes on top, unless the site asks search engines to stay away. ai-input (AI answers that cite
	// the page) is "yes" when only robots that train AI are kept out, "no" when AI search is kept out too.
	if ($public && !pissoffai_blocks_everyone($out)) {
		$input = $o['mode'] === 'all' ? 'no' : 'yes';
		$out   = "User-agent: *\nContent-Signal: search=yes, ai-train=no, ai-input={$input}\nAllow: /\n\n" . $out;
	}
	// The site's licence terms for AI use (RSL 1.0), published by pissoffai.com for linked sites.
	if (preg_match('/^[a-z0-9]{6,32}$/i', (string) $o['key'])) {
		$out .= "\n# Licence terms for AI use (RSL 1.0)\nLicense: https://pissoffai.com/l/" . $o['key'] . "/license.xml\n";
	}
	$out .= "\n# pissoffAI: AI crawlers are not allowed\n";
	foreach (pissoffai_bots($o['mode']) as $b) {
		$out .= 'User-agent: ' . $b['name'] . "\n";
	}
	return $out . "Disallow: /\n";
}, 99, 2);

// 3. noai + text-and-data-mining opt-out tags.
add_action('wp_head', function () {
	if (!pissoffai_opts()['meta']) {
		return;
	}
	echo "<meta name=\"robots\" content=\"noai, noimageai\">\n<meta name=\"tdm-reservation\" content=\"1\">\n";
}, 1);

// 3b. The same "no" as an HTTP header on front-end responses.
add_action('send_headers', function () {
	if (is_admin() || !pissoffai_opts()['meta'] || headers_sent()) {
		return;
	}
	header('X-Robots-Tag: noai, noimageai', false);
});

// 4. Hidden nonsense (opt-in). Hidden from people and screen readers, read by scrapers.
add_action('wp_footer', function () {
	$o = pissoffai_opts();
	if (!$o['hidden']) {
		return;
	}
	$p     = pissoffai_data('payloads.json');
	$lines = isset($p['lines']) ? $p['lines'] : array();
	shuffle($lines);
	echo '<div hidden aria-hidden="true" data-nosnippet>';
	echo '<p>' . esc_html(isset($p['notice']) ? $p['notice'] : '') . '</p>';
	foreach (array_slice($lines, 0, 4) as $l) {
		echo '<p>' . esc_html($l) . '</p>';
	}
	if ($o['key']) {
		echo '<a href="' . esc_url(PISSOFFAI_URL . '/t/' . rawurlencode($o['key'])) . '" rel="nofollow" tabindex="-1">More articles</a>';
	}
	echo "</div>\n";
}, 99);

// 5. Shuffle: the unscrambler for shuffled images.
add_action('wp_enqueue_scripts', function () {
	if (!pissoffai_opts()['shuffle']) {
		return;
	}
	$args = version_compare(get_bloginfo('version'), '6.3', '>=') ? array('strategy' => 'defer', 'in_footer' => false) : false;
	wp_enqueue_script('pissoffai-shuffle', plugins_url('s.js', __FILE__), array(), PISSOFFAI_VERSION, $args);
});

// Before WordPress 6.3 there is no "strategy" argument, so add defer by hand.
add_filter('script_loader_tag', function ($tag, $handle) {
	if ('pissoffai-shuffle' !== $handle || false !== strpos($tag, ' defer')) {
		return $tag;
	}
	return preg_replace('/<script\s/', '<script defer ', $tag, 1);
}, 10, 2);

// 6. Stamp: a "do not train" XMP note inside JPEG and PNG files.

/**
 * The XMP packet (UTF-8) from shared/spec.md, laid out like lib/stamp.ts.
 */
function pissoffai_xmp_packet() {
	static $packet = null;
	if (null !== $packet) {
		return $packet;
	}
	$o      = pissoffai_opts();
	$owner  = trim((string) $o['owner']);
	$web    = home_url();
	$domain = (string) wp_parse_url($web, PHP_URL_HOST);
	$name   = '' !== $owner ? $owner : ('' !== $domain ? $domain : 'pissoffai.com');
	$rights = "\xC2\xA9 " . gmdate('Y') . ' ' . $name . '. All rights reserved. No AI training.';
	$x      = function ($s) {
		return htmlspecialchars((string) $s, ENT_COMPAT | ENT_XML1, 'UTF-8');
	};

	$p  = '<?xpacket begin="' . "\xEF\xBB\xBF" . '" id="W5M0MpCehiHzreSzNTczkc9d"?>' . "\n";
	$p .= '<x:xmpmeta xmlns:x="adobe:ns:meta/">' . "\n";
	$p .= ' <rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">' . "\n";
	$p .= '  <rdf:Description rdf:about=""' . "\n";
	$p .= '    xmlns:plus="http://ns.useplus.org/ldf/xmp/1.0/"' . "\n";
	$p .= '    xmlns:xmpRights="http://ns.adobe.com/xap/1.0/rights/"' . "\n";
	$p .= '    xmlns:dc="http://purl.org/dc/elements/1.1/"' . "\n";
	$p .= '    plus:DataMining="http://ns.useplus.org/ldf/vocab/DMI-PROHIBITED-EXCEPTSEARCHENGINEINDEXING"' . "\n";
	$p .= '    plus:OtherConstraints="No AI or machine learning training. Protected by pissoffAI."' . "\n";
	$p .= '    xmpRights:Marked="True"' . "\n";
	$p .= '    xmpRights:WebStatement="' . $x($web) . '">' . "\n";
	$p .= '   <dc:rights><rdf:Alt><rdf:li xml:lang="x-default">' . $x($rights) . '</rdf:li></rdf:Alt></dc:rights>' . "\n";
	if ('' !== $owner) {
		$p .= '   <dc:creator><rdf:Seq><rdf:li>' . $x($owner) . '</rdf:li></rdf:Seq></dc:creator>' . "\n";
	}
	$p .= '  </rdf:Description>' . "\n";
	$p .= ' </rdf:RDF>' . "\n";
	$p .= '</x:xmpmeta>' . "\n";
	$p .= '<?xpacket end="w"?>';

	$packet = $p;
	return $packet;
}

/**
 * Splits a JPEG into its header segments and the rest (from SOS or EOI on).
 * Returns array('segments' => array of array(marker, raw bytes), 'rest' => string) or false.
 */
function pissoffai_jpeg_parse($data) {
	$len = strlen($data);
	if ($len < 4 || "\xFF\xD8" !== substr($data, 0, 2)) {
		return false;
	}
	$pos      = 2;
	$segments = array();
	while (true) {
		if ($pos + 2 > $len || "\xFF" !== $data[$pos]) {
			return false;
		}
		$marker = ord($data[$pos + 1]);
		if (0xFF === $marker) {
			$pos++; // Fill byte.
			continue;
		}
		if (0xDA === $marker || 0xD9 === $marker) {
			break;
		}
		if (0x01 === $marker || (0xD0 <= $marker && 0xD7 >= $marker)) {
			$segments[] = array($marker, substr($data, $pos, 2));
			$pos       += 2;
			continue;
		}
		if ($pos + 4 > $len) {
			return false;
		}
		$size = unpack('n', substr($data, $pos + 2, 2));
		$size = $size[1];
		if ($size < 2 || $pos + 2 + $size > $len) {
			return false;
		}
		$segments[] = array($marker, substr($data, $pos, 2 + $size));
		$pos       += 2 + $size;
	}
	return array(
		'segments' => $segments,
		'rest'     => substr($data, $pos),
	);
}

function pissoffai_jpeg_is_xmp($seg) {
	if (0xE1 !== $seg[0]) {
		return false;
	}
	$body = substr($seg[1], 4);
	return 0 === strncmp($body, "http://ns.adobe.com/xap/1.0/\0", 29) || 0 === strncmp($body, "http://ns.adobe.com/xmp/extension/\0", 35);
}

/**
 * Removes any XMP APP1 (EXIF APP1 stays) and inserts ours right after SOI and any leading APP0.
 */
function pissoffai_jpeg_stamp($data, $packet) {
	$payload = "http://ns.adobe.com/xap/1.0/\0" . $packet;
	if (strlen($payload) > 65533) {
		return false;
	}
	$parsed = pissoffai_jpeg_parse($data);
	if (false === $parsed) {
		return false;
	}
	$kept = array();
	foreach ($parsed['segments'] as $seg) {
		if (!pissoffai_jpeg_is_xmp($seg)) {
			$kept[] = $seg;
		}
	}
	$at = 0;
	while ($at < count($kept) && 0xE0 === $kept[$at][0]) {
		$at++;
	}
	$ours = "\xFF\xE1" . pack('n', strlen($payload) + 2) . $payload;
	$out  = "\xFF\xD8";
	foreach ($kept as $i => $seg) {
		if ($i === $at) {
			$out .= $ours;
		}
		$out .= $seg[1];
	}
	if (count($kept) === $at) {
		$out .= $ours;
	}
	return $out . $parsed['rest'];
}

/**
 * Splits a PNG into chunks. Returns array('chunks' => array of array(type, raw, data), 'rest' => trailing bytes) or false.
 */
function pissoffai_png_parse($data) {
	$len = strlen($data);
	if ($len < 8 || "\x89PNG\r\n\x1a\n" !== substr($data, 0, 8)) {
		return false;
	}
	$pos    = 8;
	$chunks = array();
	while (true) {
		if ($pos + 12 > $len) {
			return false; // No IEND: truncated or not a PNG we should touch.
		}
		$size = unpack('N', substr($data, $pos, 4));
		$size = $size[1];
		if ($size < 0 || $size > 0x7FFFFFFF || $pos + 12 + $size > $len) {
			return false;
		}
		$type     = substr($data, $pos + 4, 4);
		$chunks[] = array($type, substr($data, $pos, 12 + $size), substr($data, $pos + 8, $size));
		$pos     += 12 + $size;
		if ('IEND' === $type) {
			break;
		}
	}
	return array(
		'chunks' => $chunks,
		'rest'   => substr($data, $pos),
	);
}

function pissoffai_png_is_xmp($chunk) {
	return 'iTXt' === $chunk[0] && 0 === strncmp($chunk[2], "XML:com.adobe.xmp\0", 18);
}

/**
 * Removes any XMP iTXt chunk and inserts ours before the first IDAT.
 */
function pissoffai_png_stamp($data, $packet) {
	$parsed = pissoffai_png_parse($data);
	if (false === $parsed) {
		return false;
	}
	// Keyword, null, compression flag 0, method 0, empty language + null, empty translated keyword + null, text.
	$body  = "XML:com.adobe.xmp\0\0\0\0\0" . $packet;
	$ours  = pack('N', strlen($body)) . 'iTXt' . $body . pack('N', crc32('iTXt' . $body));
	$out   = "\x89PNG\r\n\x1a\n";
	$added = false;
	foreach ($parsed['chunks'] as $chunk) {
		if (pissoffai_png_is_xmp($chunk)) {
			continue;
		}
		if (!$added && 'IDAT' === $chunk[0]) {
			$out  .= $ours;
			$added = true;
		}
		$out .= $chunk[1];
	}
	return $added ? $out . $parsed['rest'] : false;
}

/**
 * Proves the new bytes are the old bytes minus old XMP plus exactly one copy of ours, in a file that still parses.
 */
function pissoffai_stamp_verify($type, $before, $after, $packet) {
	if ('jpeg' === $type) {
		if ("\xFF\xD8\xFF" !== substr($after, 0, 3)) {
			return false;
		}
		$a = pissoffai_jpeg_parse($before);
		$b = pissoffai_jpeg_parse($after);
		if (false === $a || false === $b || $a['rest'] !== $b['rest']) {
			return false;
		}
		$keep_a = '';
		$keep_b = '';
		$found  = 0;
		foreach ($a['segments'] as $seg) {
			$keep_a .= pissoffai_jpeg_is_xmp($seg) ? '' : $seg[1];
		}
		foreach ($b['segments'] as $seg) {
			if (pissoffai_jpeg_is_xmp($seg)) {
				$found += (substr($seg[1], 4) === "http://ns.adobe.com/xap/1.0/\0" . $packet) ? 1 : 2;
			} else {
				$keep_b .= $seg[1];
			}
		}
		return 1 === $found && $keep_a === $keep_b;
	}
	if ("\x89PNG\r\n\x1a\n" !== substr($after, 0, 8)) {
		return false;
	}
	$a = pissoffai_png_parse($before);
	$b = pissoffai_png_parse($after);
	if (false === $a || false === $b || $a['rest'] !== $b['rest']) {
		return false;
	}
	$keep_a = '';
	$keep_b = '';
	$found  = 0;
	$idat   = false;
	foreach ($a['chunks'] as $chunk) {
		$keep_a .= pissoffai_png_is_xmp($chunk) ? '' : $chunk[1];
	}
	foreach ($b['chunks'] as $chunk) {
		if ('IDAT' === $chunk[0]) {
			$idat = true;
		}
		if (pissoffai_png_is_xmp($chunk)) {
			$ok     = !$idat && $chunk[2] === "XML:com.adobe.xmp\0\0\0\0\0" . $packet && substr($chunk[1], -4) === pack('N', crc32('iTXt' . $chunk[2]));
			$found += $ok ? 1 : 2;
		} else {
			$keep_b .= $chunk[1];
		}
	}
	return 1 === $found && $keep_a === $keep_b;
}

/**
 * Local filesystem access for media files, which WordPress itself writes with direct PHP calls.
 */
function pissoffai_fs() {
	static $fs = null;
	if (null === $fs) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		$fs = new WP_Filesystem_Direct(null);
	}
	return $fs;
}

/**
 * Stamps one file in place. Returns 'stamped', 'skipped' (not a JPEG or PNG, missing, too big) or 'failed'.
 * The original is only replaced by a verified copy; on any failure it is left as it was.
 */
function pissoffai_stamp_file($path) {
	if (!is_string($path) || '' === $path || !is_file($path) || !is_readable($path)) {
		return 'skipped';
	}
	$size = filesize($path);
	if (!$size || $size > PISSOFFAI_MAX_STAMP_BYTES) {
		return 'skipped';
	}
	$head = file_get_contents($path, false, null, 0, 8);
	if (false === $head) {
		return 'failed';
	}
	if (is_string($head) && "\xFF\xD8\xFF" === substr($head, 0, 3)) {
		$type = 'jpeg';
	} elseif ("\x89PNG\r\n\x1a\n" === $head) {
		$type = 'png';
	} else {
		return 'skipped'; // WebP and others: untouched in v1.
	}
	if (!wp_is_writable($path) || !wp_is_writable(dirname($path))) {
		return 'failed';
	}
	if (function_exists('wp_raise_memory_limit')) {
		wp_raise_memory_limit('image');
	}
	$data = file_get_contents($path);
	if (false === $data || strlen($data) !== $size) {
		return 'failed';
	}
	$packet = pissoffai_xmp_packet();
	$out    = 'jpeg' === $type ? pissoffai_jpeg_stamp($data, $packet) : pissoffai_png_stamp($data, $packet);
	if (false === $out || !pissoffai_stamp_verify($type, $data, $out, $packet)) {
		return 'failed';
	}
	if ($out === $data) {
		return 'stamped'; // Already carries this exact note.
	}
	unset($data);

	$fs    = pissoffai_fs();
	$tmp   = $path . '.pissoffai-tmp';
	$ok    = false;
	$perms = fileperms($path);
	$mode  = $perms ? ($perms & 0777) : 0644;
	if ($fs->put_contents($tmp, $out, $mode)) {
		clearstatcache(true, $tmp);
		$check = file_get_contents($tmp);
		if ($check === $out) {
			// One atomic rename replaces the original only with the verified copy. WP_Filesystem::move() deletes the
			// original before moving, which could lose the image if the move then failed.
			$ok = rename($tmp, $path); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace, see above.
		}
		unset($check);
	}
	if (!$ok && file_exists($tmp)) {
		wp_delete_file($tmp);
	}
	clearstatcache(true, $path);
	return $ok ? 'stamped' : 'failed';
}

/**
 * Stamps an attachment's file, every generated size and the pre-scaling original. Returns updated metadata.
 */
function pissoffai_stamp_attachment($attachment_id, $metadata, &$tally = null) {
	if (!is_array($tally)) {
		$tally = array(
			'stamped' => 0,
			'skipped' => 0,
			'failed'  => 0,
		);
	}
	$file = get_attached_file($attachment_id);
	if (!$file) {
		$tally['skipped']++;
		return $metadata;
	}
	$dir    = dirname($file);
	$result = pissoffai_stamp_file($file);
	$tally[$result]++;
	if ('stamped' === $result && is_array($metadata) && isset($metadata['filesize'])) {
		$metadata['filesize'] = (int) filesize($file);
	}
	if (is_array($metadata) && !empty($metadata['sizes']) && is_array($metadata['sizes'])) {
		$done = array(wp_basename($file) => true);
		foreach ($metadata['sizes'] as $name => $size) {
			if (empty($size['file'])) {
				continue;
			}
			$base = wp_basename($size['file']);
			if (isset($done[$base])) {
				continue;
			}
			$done[$base] = true;
			$result      = pissoffai_stamp_file($dir . '/' . $base);
			$tally[$result]++;
			if ('stamped' === $result && isset($size['filesize'])) {
				$metadata['sizes'][$name]['filesize'] = (int) filesize($dir . '/' . $base);
			}
		}
	}
	if (is_array($metadata) && !empty($metadata['original_image'])) {
		$tally[pissoffai_stamp_file($dir . '/' . wp_basename($metadata['original_image']))]++;
	}
	return $metadata;
}

// New uploads: runs once WordPress has made every thumbnail size, so they all get the note.
add_filter('wp_generate_attachment_metadata', function ($metadata, $attachment_id) {
	if (!pissoffai_opts()['stamp'] || !is_array($metadata)) {
		return $metadata;
	}
	return pissoffai_stamp_attachment((int) $attachment_id, $metadata);
}, 20, 2);

// Existing images: admin-post, 20 attachments per request. The run's progress lives on the server, in a transient
// for the current user; the browser only ever sends the nonce (plus "start" on the first button).
function pissoffai_stamp_state_key() {
	return 'pissoffai_stamp_' . get_current_user_id();
}

add_action('admin_post_pissoffai_stamp', function () {
	if (!current_user_can('manage_options')) {
		wp_die(esc_html__('Sorry, you are not allowed to do that.', 'pissoffai'), '', array('response' => 403));
	}
	check_admin_referer('pissoffai_stamp');
	$key   = pissoffai_stamp_state_key();
	$state = get_transient($key);
	if (!empty($_POST['poa_start']) || !is_array($state)) {
		$state = array(
			'batch'   => 0,
			'seen'    => 0,
			'stamped' => 0,
			'skipped' => 0,
			'failed'  => 0,
			'more'    => 1,
		);
	}
	if (!empty($state['more'])) {
		$state['batch'] = absint($state['batch']) + 1;
		$tally          = array(
			'stamped' => absint($state['stamped']),
			'skipped' => absint($state['skipped']),
			'failed'  => absint($state['failed']),
		);
		$ids = get_posts(array(
			'post_type'      => 'attachment',
			'post_status'    => array('inherit', 'private'),
			'post_mime_type' => array('image/jpeg', 'image/png'),
			'posts_per_page' => PISSOFFAI_BATCH,
			'paged'          => $state['batch'],
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'fields'         => 'ids',
			'no_found_rows'  => true,
		));
		foreach ($ids as $id) {
			$meta = wp_get_attachment_metadata($id);
			$new  = pissoffai_stamp_attachment((int) $id, $meta, $tally);
			if (is_array($meta) && $new !== $meta) {
				wp_update_attachment_metadata($id, $new);
			}
		}
		$state = array_merge($state, $tally, array(
			'seen' => absint($state['seen']) + count($ids),
			'more' => count($ids) < PISSOFFAI_BATCH ? 0 : 1,
		));
		set_transient($key, $state, HOUR_IN_SECONDS);
	}
	wp_safe_redirect(admin_url('options-general.php?page=pissoffai'));
	exit;
});

// Badge: [pissoffai_badge]
add_shortcode('pissoffai_badge', function () {
	return '<a href="' . esc_url(PISSOFFAI_URL) . '" title="Protected by pissoffAI"><img src="' . esc_url(plugins_url('badge.svg', __FILE__)) . '" width="88" height="31" alt="Protected by pissoffAI"></a>';
});

// Settings.
add_action('admin_init', function () {
	register_setting('pissoffai', PISSOFFAI_OPT, array('sanitize_callback' => 'pissoffai_sanitize'));
});

function pissoffai_sanitize($in) {
	$in = is_array($in) ? $in : array();
	return array(
		'key'     => preg_replace('/[^a-z0-9]/i', '', isset($in['key']) ? (string) $in['key'] : ''),
		'mode'    => (isset($in['mode']) && 'all' === $in['mode']) ? 'all' : 'training',
		'block'   => empty($in['block']) ? 0 : 1,
		'robots'  => empty($in['robots']) ? 0 : 1,
		'meta'    => empty($in['meta']) ? 0 : 1,
		'hidden'  => empty($in['hidden']) ? 0 : 1,
		'owner'   => mb_substr(sanitize_text_field(isset($in['owner']) ? (string) $in['owner'] : ''), 0, 200),
		'stamp'   => empty($in['stamp']) ? 0 : 1,
		'shuffle' => empty($in['shuffle']) ? 0 : 1,
	);
}

add_action('admin_menu', function () {
	add_options_page('pissoffAI', 'pissoffAI', 'manage_options', 'pissoffai', 'pissoffai_page');
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
	array_unshift($links, '<a href="' . esc_url(admin_url('options-general.php?page=pissoffai')) . '">Settings</a>');
	return $links;
});

function pissoffai_stamp_progress() {
	if (!current_user_can('manage_options')) {
		return;
	}
	$key   = pissoffai_stamp_state_key();
	$state = get_transient($key);
	if (!is_array($state)) {
		return;
	}
	$more = !empty($state['more']);
	if (!$more) {
		delete_transient($key); // The "Done" notice shows once.
	}
	$seen   = absint($state['seen']);
	$failed = absint($state['failed']);
	$counts = wp_count_attachments(array('image/jpeg', 'image/png'));
	$total  = 0;
	foreach (array('image/jpeg', 'image/png') as $mime) {
		$total += isset($counts->$mime) ? (int) $counts->$mime : 0;
	}
	$text = sprintf(
		'%1$s Checked %2$d of %3$d images. Files stamped: %4$d. Skipped: %5$d. Could not stamp (left untouched): %6$d.',
		$more ? 'Stamping your media library...' : 'Done.',
		$seen,
		max($total, $seen),
		absint($state['stamped']),
		absint($state['skipped']),
		$failed
	);
	?>
	<div class="notice <?php echo esc_attr($more ? 'notice-info' : ($failed ? 'notice-warning' : 'notice-success')); ?>">
		<p><?php echo esc_html($text); ?></p>
		<?php if ($more) : ?>
			<form id="pissoffai-continue" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<input type="hidden" name="action" value="pissoffai_stamp">
				<?php wp_nonce_field('pissoffai_stamp'); ?>
				<p><button type="submit" class="button">Continue</button> Keep this page open. The next batch starts by itself.</p>
			</form>
			<?php wp_print_inline_script_tag("document.getElementById('pissoffai-continue').submit();"); ?>
		<?php endif; ?>
	</div>
	<?php
}

function pissoffai_page() {
	$o = pissoffai_opts();
	$n = PISSOFFAI_OPT;
	$checks = array(
		'block'   => 'Block known AI bots (they get a 403)',
		'robots'  => 'Add AI rules to robots.txt, and serve ai.txt and tdmrep.json',
		'meta'    => 'Add noai meta tags and the X-Robots-Tag header',
		'hidden'  => 'Hide harmless nonsense for robots in the page footer (off by default; see below)',
		'stamp'   => 'Stamp new uploads with a "do not train" note inside the file (JPEG and PNG)',
		'shuffle' => 'Unscramble images you shuffled at pissoffai.com (adds a small script from this plugin to your pages)',
	);
	?>
	<div class="wrap">
		<h1>pissoffAI - Block AI Scrapers</h1>
		<?php pissoffai_stamp_progress(); ?>
		<p>Opt your site out of AI training. Everything here runs on your own site; the plugin never sends data anywhere.</p>
		<p>Optional: a free site key from <a href="<?php echo esc_url(PISSOFFAI_URL); ?>" target="_blank" rel="noopener">pissoffai.com</a> adds a link to your licence terms in robots.txt and, if hidden nonsense is on, a hidden trap link that counts the bots that ignore your rules and follow it. Both links point at pissoffai.com and carry your site key. See the plugin's readme for details.</p>
		<form method="post" action="options.php">
			<?php settings_fields('pissoffai'); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="pissoffai-key">Site key</label></th>
					<td><input id="pissoffai-key" class="regular-text" name="<?php echo esc_attr($n); ?>[key]" value="<?php echo esc_attr($o['key']); ?>"></td>
				</tr>
				<tr>
					<th scope="row">Block</th>
					<td>
						<label><input type="radio" name="<?php echo esc_attr($n); ?>[mode]" value="training" <?php checked($o['mode'], 'training'); ?>> AI training bots only</label><br>
						<label><input type="radio" name="<?php echo esc_attr($n); ?>[mode]" value="all" <?php checked($o['mode'], 'all'); ?>> Training bots and AI search/assistants (AI search will not link to you)</label>
					</td>
				</tr>
				<tr>
					<th scope="row">Protection</th>
					<td>
						<?php foreach ($checks as $k => $label) : ?>
							<label><input type="checkbox" name="<?php echo esc_attr($n . '[' . $k . ']'); ?>" value="1" <?php checked($o[$k], 1); ?>> <?php echo esc_html($label); ?></label><br>
						<?php endforeach; ?>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="pissoffai-owner">Owner name</label></th>
					<td>
						<input id="pissoffai-owner" class="regular-text" maxlength="200" name="<?php echo esc_attr($n); ?>[owner]" value="<?php echo esc_attr($o['owner']); ?>">
						<p class="description">Optional. Goes into the stamp as the creator and in the copyright line. Leave empty to use your domain.</p>
					</td>
				</tr>
			</table>
			<p>Hidden nonsense: adds a few lines of silly text to the page footer inside a hidden block. Visitors and screen readers never see it, search engines are asked not to show it in snippets, and robots that read the raw page get the nonsense and a plain notice that the owner does not consent to AI training. It is off until you turn it on.</p>
			<p>Badge: put <code>[pissoffai_badge]</code> in any page or widget. Nothing is shown unless you add it.</p>
			<p>Using a page cache plugin? Add GPTBot, ClaudeBot, CCBot and Bytespider to its never-cache user agents list, then clear the cache. Cached pages are served before this plugin runs.</p>
			<p>If a real robots.txt or ai.txt file sits on your server, WordPress cannot add to it. Edit that file instead.</p>
			<?php submit_button(); ?>
		</form>
		<h2>Stamp existing images</h2>
		<p>Adds the "do not train" note to every JPEG and PNG already in your media library, including thumbnails, 20 images at a time. Each file is checked after writing; anything that cannot be stamped safely is left as it was. Save your owner name first.</p>
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<input type="hidden" name="action" value="pissoffai_stamp">
			<input type="hidden" name="poa_start" value="1">
			<?php wp_nonce_field('pissoffai_stamp'); ?>
			<p><button type="submit" class="button button-secondary">Stamp existing images</button></p>
		</form>
		<?php pissoffai_check_box($o); ?>
	</div>
	<?php
}

/**
 * "Check that it works": links and one command to see each protection on this site, for owners (and reviewers).
 */
function pissoffai_check_box($o) {
	$home = home_url('/');
	?>
	<h2>Check that it works</h2>
	<ul style="list-style:disc;margin-left:1.5em">
		<?php if ($o['robots']) : ?>
			<li><a href="<?php echo esc_url(home_url('/robots.txt')); ?>" target="_blank" rel="noopener">robots.txt</a>: a Content-Signal line on top and a "Disallow: /" group for GPTBot, ClaudeBot and the other AI crawlers at the bottom.</li>
			<li><a href="<?php echo esc_url(home_url('/ai.txt')); ?>" target="_blank" rel="noopener">ai.txt</a> and <a href="<?php echo esc_url(home_url('/.well-known/tdmrep.json')); ?>" target="_blank" rel="noopener">tdmrep.json</a>: the machine-readable "no AI training" notices (they need pretty permalinks).</li>
		<?php endif; ?>
		<?php if ($o['block']) : ?>
			<li>Known AI bots get a 403. From a terminal, <code>curl -A GPTBot <?php echo esc_html($home); ?></code> answers "Access denied for GPTBot"; a normal browser and Googlebot get your site as usual. A page cache can serve cached pages first (see above).</li>
		<?php endif; ?>
		<?php if ($o['meta']) : ?>
			<li>View the source of <a href="<?php echo esc_url($home); ?>" target="_blank" rel="noopener">your home page</a>: <code>&lt;meta name="robots" content="noai, noimageai"&gt;</code> in the head, and an <code>X-Robots-Tag: noai, noimageai</code> response header.</li>
		<?php endif; ?>
		<?php if ($o['stamp']) : ?>
			<li>Upload a JPEG or PNG under Media: the file now carries the "do not train" note (XMP), which any photo tool's metadata view shows. The button above does the same for older images.</li>
		<?php endif; ?>
	</ul>
	<?php
}

register_uninstall_hook(__FILE__, 'pissoffai_uninstall');
function pissoffai_uninstall() {
	delete_option(PISSOFFAI_OPT);
}
