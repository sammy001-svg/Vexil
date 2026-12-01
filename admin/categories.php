<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$pageTitle    = 'Categories and Prices';
$pageSubtitle = 'What each donor tier pays, and what it requires';

if (is_post()) {
    require_admin();
    csrf_verify();
    $action = input('action');

    try {
        if ($action === 'save') {
            $id      = (int) input('id');
            $price   = (int) round(((float) str_replace(',', '', input('price'))) * 100);
            $name    = input('name');
            $slug    = input('slug') !== '' ? slugify(input('slug')) : slugify($name);

            if ($name === '')  { throw new RuntimeException('The category needs a name.'); }
            if ($slug === '')  { throw new RuntimeException('The category needs a URL slug.'); }
            if ($price <= 0)   { throw new RuntimeException('Enter a compensation rate above zero.'); }

            // The field is in whole currency units, not cents. A value this large
            // is almost always a mistyped figure (or cents entered by accident),
            // and it would otherwise quietly break the homepage figures.
            if ($price > 5000000) {
                throw new RuntimeException(
                    'That compensation rate is ' . money($price) . ' per collection, which looks '
                    . 'like a typing mistake. Enter the amount in whole ' . CURRENCY
                    . ', for example 750 for ' . money(75000) . '. If you really meant it, '
                    . 'set it directly in the database.'
                );
            }

            $fee = (int) round((float) str_replace(array(',', ' '), '', input('registration_fee_kes')));
            if ($fee < 0) {
                throw new RuntimeException('A registration fee cannot be negative. Use 0 for a free package.');
            }
            if ($fee > 1000000) {
                throw new RuntimeException(
                    'A registration fee of KES ' . number_format($fee) . ' looks like a typing '
                    . 'mistake. Enter whole shillings, for example 1500. M-Pesa also rejects '
                    . 'single transactions above its own limit.'
                );
            }

            $data = array(
                'slug'                 => $slug,
                'name'                 => $name,
                'tagline'              => input('tagline'),
                'description'          => input('description'),
                'price_cents'          => $price,
                'registration_fee_kes' => $fee,
                'screening_level' => input('screening_level'),
                'monthly_cap'     => max(1, (int) input('monthly_cap')),
                'requirements'    => input('requirements'),
                'benefits'        => input('benefits'),
                'photo_key'       => input('photo_key'),
                'is_featured'     => input('is_featured') !== '' ? 1 : 0,
                'is_active'       => input('is_active')   !== '' ? 1 : 0,
                'sort_order'      => (int) input('sort_order'),
            );

            $clash = scalar('SELECT id FROM categories WHERE slug = ? AND id <> ?', array($slug, $id));
            if ($clash) { throw new RuntimeException('Another category already uses the slug "' . $slug . '".'); }

            if ($id > 0) {
                update_row('categories', $data, 'id = ?', array($id));
                audit('category.update', 'category', $id, array('price_cents' => $price));
                flash('success', 'Category "' . e($name) . '" saved.');
            } else {
                $newId = insert('categories', $data);
                audit('category.create', 'category', $newId);
                flash('success', 'Category "' . e($name) . '" created.');
            }

        } elseif ($action === 'toggle') {
            $id = (int) input('id');
            $to = (int) input('to');
            update_row('categories', array('is_active' => $to), 'id = ?', array($id));
            audit('category.toggle', 'category', $id, array('is_active' => $to));
            flash('success', $to ? 'Category is now visible on the site.' : 'Category hidden from the site.');

        } elseif ($action === 'delete') {
            require_super_admin();
            $id   = (int) input('id');
            $used = (int) scalar('SELECT COUNT(*) FROM applications WHERE category_id = ?', array($id), 0);
            if ($used > 0) {
                throw new RuntimeException('That category has ' . $used . ' application(s) attached. '
                    . 'Hide it instead of deleting it so the records stay intact.');
            }
            q('DELETE FROM categories WHERE id = ?', array($id));
            audit('category.delete', 'category', $id);
            flash('success', 'Category deleted.');
        }
    } catch (Exception $ex) {
        flash('error', e($ex->getMessage()));
    }
    redirect('admin/categories.php');
}

require_once __DIR__ . '/_header.php';

$editId = (int) query('edit', 0);
$edit   = $editId ? category_find($editId) : null;
$isNew  = query('new', '') !== '';
$cats   = categories_all();

$blank = array(
    'id' => 0, 'slug' => '', 'name' => '', 'tagline' => '', 'description' => '',
    'price_cents' => 0, 'registration_fee_kes' => 0, 'screening_level' => '', 'monthly_cap' => 8,
    'requirements' => '', 'benefits' => '', 'photo_key' => 'cat-standard',
    'is_featured' => 0, 'is_active' => 1, 'sort_order' => (count($cats) + 1) * 10,
);
$f = $edit ? $edit : $blank;
$photoKeys = array_keys(photo_manifest());
?>

<div class="toolbar">
  <h2>Donor categories</h2>
  <div class="btn-row">
    <a class="btn btn--ghost btn--sm" href="<?= e(url('categories.php')) ?>" target="_blank" rel="noopener">
      View the public page
    </a>
    <a class="btn btn--sm" href="<?= e(url('admin/categories.php?new=1')) ?>">Add a category</a>
  </div>
</div>

<div class="panel" style="margin-bottom:1.4rem">
  <div class="table-wrap">
    <table class="table">
      <thead>
        <tr>
          <th>Order</th><th>Category</th><th class="num">Pays donor</th><th class="num">Reg. fee</th>
          <th class="num">Cap</th><th class="num">Enrolled</th><th>Visible</th><th class="num">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($cats as $c):
          $enrolled = (int) scalar('SELECT COUNT(*) FROM users WHERE category_id = ? AND donor_status = "approved"',
              array($c['id']), 0); ?>
          <tr>
            <td class="num mono-sm"><?= (int) $c['sort_order'] ?></td>
            <td>
              <span class="table__primary"><?= e($c['name']) ?>
                <?php if ((int) $c['is_featured']): ?> <?= badge('approved', 'Featured') ?><?php endif; ?>
              </span>
              <span class="table__sub"><code><?= e($c['slug']) ?></code> &middot; <?= e($c['screening_level']) ?></span>
            </td>
            <td class="num"><strong><?= e(money($c['price_cents'])) ?></strong></td>
            <td class="num nowrap">
              <?php if ((int) $c['registration_fee_kes'] > 0): ?>
                KES&nbsp;<?= number_format((int) $c['registration_fee_kes']) ?>
              <?php else: ?>
                <span class="muted">free</span>
              <?php endif; ?>
            </td>
            <td class="num"><?= (int) $c['monthly_cap'] ?>/mo</td>
            <td class="num"><?= $enrolled ?></td>
            <td><?= (int) $c['is_active'] ? badge('active', 'Visible') : badge('cancelled', 'Hidden') ?></td>
            <td class="num">
              <div class="table__actions">
                <a class="btn btn--sm btn--outline" href="<?= e(url('admin/categories.php?edit=' . (int) $c['id'])) ?>">Edit</a>
                <form method="post" class="inline-form">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="toggle">
                  <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                  <input type="hidden" name="to" value="<?= (int) $c['is_active'] ? 0 : 1 ?>">
                  <button class="btn btn--sm btn--ghost" type="submit">
                    <?= (int) $c['is_active'] ? 'Hide' : 'Show' ?>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php if ($edit || $isNew): ?>
  <div class="panel" id="editor">
    <div class="panel__head">
      <h2><?= $edit ? 'Edit: ' . e($edit['name']) : 'New category' ?></h2>
      <a href="<?= e(url('admin/categories.php')) ?>" style="font-size:.85rem">Close</a>
    </div>
    <div class="panel__body">
      <form method="post" data-guard>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $f['id'] ?>">

        <div class="form-grid">
          <div class="field">
            <label class="label" for="name">Name <span class="req">*</span></label>
            <input class="input" type="text" id="name" name="name" value="<?= e($f['name']) ?>" required>
          </div>
          <div class="field">
            <label class="label" for="slug">URL slug</label>
            <input class="input" type="text" id="slug" name="slug" value="<?= e($f['slug']) ?>"
                   placeholder="auto-generated from the name">
          </div>
          <div class="field">
            <label class="label" for="price">Compensation per collection <span class="req">*</span></label>
            <div class="input-group input-group--prefix">
              <span class="input-group__addon"><?= e(CURRENCY) ?></span>
              <input class="input" type="text" id="price" name="price" inputmode="decimal" required
                     value="<?= e(number_format($f['price_cents'] / 100, 2, '.', '')) ?>">
            </div>
            <span class="hint">This is what the homepage shows and what a donor is credited per session.</span>
          </div>
          <div class="field">
            <label class="label" for="registration_fee_kes">Registration fee (KES)</label>
            <div class="input-group input-group--prefix">
              <span class="input-group__addon">KES</span>
              <input class="input" type="number" id="registration_fee_kes" name="registration_fee_kes"
                     min="0" step="1" value="<?= (int) $f['registration_fee_kes'] ?>">
            </div>
            <span class="hint">
              Charged once by M-Pesa before this application reaches the review queue.
              Whole shillings only &mdash; M-Pesa does not accept cents. Enter <strong>0</strong>
              to make this package free to apply for.
            </span>
          </div>
          <div class="field">
            <label class="label" for="monthly_cap">Maximum sessions per month</label>
            <input class="input" type="number" id="monthly_cap" name="monthly_cap" min="1" max="31"
                   value="<?= (int) $f['monthly_cap'] ?>">
          </div>
          <div class="field">
            <label class="label" for="screening_level">Screening level</label>
            <input class="input" type="text" id="screening_level" name="screening_level"
                   value="<?= e($f['screening_level']) ?>" placeholder="e.g. Expanded genetic carrier screening">
          </div>
          <div class="field">
            <label class="label" for="photo_key">Card photograph</label>
            <select class="select" id="photo_key" name="photo_key">
              <?php foreach ($photoKeys as $k): ?>
                <option value="<?= e($k) ?>"<?= $f['photo_key'] === $k ? ' selected' : '' ?>><?= e($k) ?></option>
              <?php endforeach; ?>
            </select>
            <span class="hint">Keys come from includes/images.php.</span>
          </div>

          <div class="field field--full">
            <label class="label" for="tagline">Tagline</label>
            <input class="input" type="text" id="tagline" name="tagline" value="<?= e($f['tagline']) ?>"
                   maxlength="190" placeholder="One line shown under the name on the homepage card">
          </div>

          <div class="field field--full">
            <label class="label" for="description">Description</label>
            <textarea class="textarea" id="description" name="description" rows="4"><?= e($f['description']) ?></textarea>
          </div>

          <div class="field">
            <label class="label" for="requirements">Requirements</label>
            <textarea class="textarea" id="requirements" name="requirements" rows="8"><?= e($f['requirements']) ?></textarea>
            <span class="hint">One per line. Shown as a tick list.</span>
          </div>

          <div class="field">
            <label class="label" for="benefits">What the donor receives</label>
            <textarea class="textarea" id="benefits" name="benefits" rows="8"><?= e($f['benefits']) ?></textarea>
            <span class="hint">One per line.</span>
          </div>

          <div class="field">
            <label class="label" for="sort_order">Sort order</label>
            <input class="input" type="number" id="sort_order" name="sort_order" value="<?= (int) $f['sort_order'] ?>">
            <span class="hint">Lower numbers appear first.</span>
          </div>

          <div class="field">
            <label class="label">Visibility</label>
            <label class="check">
              <input type="checkbox" name="is_active" value="1"<?= (int) $f['is_active'] ? ' checked' : '' ?>>
              <span>Visible on the public site and open for applications</span>
            </label>
            <label class="check">
              <input type="checkbox" name="is_featured" value="1"<?= (int) $f['is_featured'] ? ' checked' : '' ?>>
              <span>Highlight as "Most applied for"</span>
            </label>
          </div>
        </div>

        <div class="btn-row mt-2">
          <button class="btn" type="submit" data-busy="Saving...">
            <?= $edit ? 'Save changes' : 'Create category' ?>
          </button>
          <a class="btn btn--ghost" href="<?= e(url('admin/categories.php')) ?>">Cancel</a>

          <?php if ($edit && is_super_admin()): ?>
            <span style="flex:1"></span>
          <?php endif; ?>
        </div>
      </form>

      <?php if ($edit && is_super_admin()): ?>
        <hr>
        <form method="post">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int) $edit['id'] ?>">
          <button class="btn btn--danger btn--sm" type="submit"
                  data-confirm="Delete this category permanently? This cannot be undone.">
            Delete this category
          </button>
          <span class="hint" style="display:inline;margin-left:.6rem">
            Categories with applications attached cannot be deleted &mdash; hide them instead.
          </span>
        </form>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>

<?php require_once __DIR__ . '/_footer.php'; ?>
