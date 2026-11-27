<?php
/**
 * VEXIL - download the stock photographs so the site self-hosts them.
 * ---------------------------------------------------------------------------
 * Open /tools/fetch-images.php in your browser once, signed in as an
 * administrator. Each photograph in includes/images.php is downloaded into
 * assets/img/photos/ and served locally from then on, which is faster and
 * removes the dependency on an external CDN.
 *
 * Every image is a free stock photograph from Pexels, whose licence permits
 * both hotlinking and self-hosting at no cost, including commercially, with no
 * attribution required (credits are listed anyway).
 */

require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();

$dir = BASE_PATH . '/assets/img/photos';
if (!is_dir($dir)) {
    @mkdir($dir, 0775, true);
}

$results = array();
$run     = is_post();

if ($run) {
    csrf_verify();
    @set_time_limit(300);

    foreach (photo_manifest() as $key => $meta) {
        $target = $dir . '/' . $key . '.jpg';

        if (is_file($target) && filesize($target) > 1024 && input('overwrite') === '') {
            $results[$key] = array('skip', 'already downloaded (' . round(filesize($target) / 1024) . ' KB)');
            continue;
        }

        $bytes = false;
        if (function_exists('curl_init')) {
            $ch = curl_init($meta['remote']);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT        => 30,
                CURLOPT_USERAGENT      => 'VexilImageFetcher/1.0',
            ));
            $bytes = curl_exec($ch);
            $code  = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err   = curl_error($ch);
            curl_close($ch);
            if ($bytes === false || $code !== 200) {
                $results[$key] = array('fail', $err !== '' ? $err : 'HTTP ' . $code);
                continue;
            }
        } elseif (ini_get('allow_url_fopen')) {
            $bytes = @file_get_contents($meta['remote']);
            if ($bytes === false) {
                $results[$key] = array('fail', 'file_get_contents failed');
                continue;
            }
        } else {
            $results[$key] = array('fail', 'neither cURL nor allow_url_fopen is available on this host');
            continue;
        }

        if (strlen($bytes) < 2048) {
            $results[$key] = array('fail', 'response too small to be an image');
            continue;
        }
        if (@file_put_contents($target, $bytes) === false) {
            $results[$key] = array('fail', 'could not write to assets/img/photos/ - check permissions');
            continue;
        }
        $results[$key] = array('ok', round(strlen($bytes) / 1024) . ' KB saved');
    }

    audit('images.fetch', null, null, array('count' => count($results)));
}

$pageTitle    = 'Stock Photographs';
$pageSubtitle = 'Download the site imagery so it is served from your own server';
require_once dirname(__DIR__) . '/admin/_header.php';

$manifest = photo_manifest();
$local    = 0;
foreach (array_keys($manifest) as $k) {
    if (is_file($dir . '/' . $k . '.jpg')) { $local++; }
}
?>

<div class="callout" style="margin-bottom:1.3rem">
  <strong><?= $local ?> of <?= count($manifest) ?> photographs are stored locally.</strong>
  Anything not stored locally is loaded from the Pexels CDN instead, and falls back to a
  placeholder graphic if that fails. Self-hosting is recommended for production.
</div>

<?php if ($run): ?>
  <div class="panel" style="margin-bottom:1.4rem">
    <div class="panel__head"><h2>Download results</h2></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Image</th><th>Result</th><th>Detail</th></tr></thead>
        <tbody>
          <?php foreach ($results as $key => $r): ?>
            <tr>
              <td class="table__primary"><?= e($key) ?></td>
              <td><?= badge($r[0] === 'ok' ? 'approved' : ($r[0] === 'skip' ? 'cancelled' : 'rejected'),
                            $r[0] === 'ok' ? 'Downloaded' : ($r[0] === 'skip' ? 'Skipped' : 'Failed')) ?></td>
              <td class="muted"><?= e($r[1]) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
<?php endif; ?>

<div class="admin-cols">
  <div class="panel">
    <div class="panel__head"><h2>Image manifest</h2></div>
    <div class="table-wrap">
      <table class="table">
        <thead><tr><th>Key</th><th>Used for</th><th>Source</th><th>Stored</th></tr></thead>
        <tbody>
          <?php foreach ($manifest as $key => $meta):
            $has = is_file($dir . '/' . $key . '.jpg'); ?>
            <tr>
              <td class="table__primary"><?= e($key) ?></td>
              <td class="muted" style="font-size:.85rem"><?= e(excerpt($meta['alt'], 60)) ?></td>
              <td class="muted" style="font-size:.85rem"><?= e($meta['credit']) ?></td>
              <td><?= $has ? badge('approved', 'Local') : badge('info', 'CDN') ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>

  <div>
    <div class="panel" style="margin-bottom:1.4rem">
      <div class="panel__head"><h2>Download now</h2></div>
      <div class="panel__body">
        <p class="muted" style="font-size:.9rem">
          This fetches each photograph into <code>assets/img/photos/</code>. It needs outbound
          internet access from your hosting account, which most cPanel hosts allow.
        </p>
        <form method="post" data-guard>
          <?= csrf_field() ?>
          <label class="check">
            <input type="checkbox" name="overwrite" value="1">
            <span>Re-download images already stored locally</span>
          </label>
          <button class="btn btn--block mt-1" type="submit" data-busy="Downloading, please wait...">
            Download all photographs
          </button>
        </form>
      </div>
    </div>

    <div class="panel">
      <div class="panel__head"><h2>Using your own photographs</h2></div>
      <div class="panel__body">
        <p class="muted" style="font-size:.9rem">
          To replace any image with one of your own, upload a JPEG named after its key into
          <code>assets/img/photos/</code>. For example <code>hero.jpg</code> replaces the
          homepage hero. Local files always win over the CDN, so no code change is needed.
        </p>
        <p class="muted" style="font-size:.9rem">
          Recommended sizes: hero and wide images 1600&times;1200, category cards 900&times;506,
          portraits 500&times;500.
        </p>
      </div>
    </div>
  </div>
</div>

<?php require_once dirname(__DIR__) . '/admin/_footer.php'; ?>
