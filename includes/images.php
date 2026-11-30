<?php
/**
 * VEXIL - stock photography manifest
 * ---------------------------------------------------------------------------
 * Every photograph on the site is a free stock image from Pexels. The Pexels
 * licence allows free use, including commercially, with no attribution
 * required and no cost. Photographer credits are listed anyway.
 *
 * How this works
 *   1. If assets/img/photos/<key>.jpg exists locally, that file is served.
 *   2. Otherwise the Pexels CDN URL below is served.
 *   3. If a remote image fails to load, assets/js/main.js swaps in
 *      assets/img/placeholder.svg so the layout never breaks.
 *
 * Replacing an image with your own: upload a JPEG named after its key into
 * assets/img/photos/ (for example hero.jpg). Local files always win, so no
 * code change is needed.
 *
 * To self-host the whole set at once, sign in as an administrator and open
 * /tools/fetch-images.php.
 */

/** Build a Pexels CDN URL for a photo id at a given width. */
function pexels($id, $w = 1200)
{
    return 'https://images.pexels.com/photos/' . $id . '/pexels-photo-' . $id
         . '.jpeg?auto=compress&cs=tinysrgb&fit=crop&w=' . $w;
}

function photo_manifest()
{
    return array(
        // --- Homepage carousel (wide, autoplaying) ---------------------------
        'slide-lab' => array(
            'remote' => pexels(9243745, 1800),
            'alt'    => 'Two laboratory scientists in protective equipment examining sample tubes',
            'credit' => 'Pexels - Mikhail Nilov',
        ),
        'slide-clinic' => array(
            'remote' => pexels(7579831, 1800),
            'alt'    => 'Clinician reviewing results with a patient in a bright consulting room',
            'credit' => 'Pexels - Tima Miroshnichenko',
        ),
        'slide-city' => array(
            'remote' => pexels(29069344, 1800),
            'alt'    => 'The Nairobi skyline, where the Vexil collection suite operates',
            'credit' => 'Pexels',
        ),
        'slide-science' => array(
            'remote' => pexels(8533041, 1800),
            'alt'    => 'Researchers working with laboratory equipment',
            'credit' => 'Pexels - Mikhail Nilov',
        ),

        // --- Hero and section imagery ---------------------------------------
        'hero' => array(
            'remote' => pexels(9243745, 1600),
            'alt'    => 'Two laboratory scientists in protective equipment examining sample tubes '
                      . 'beside a microscope',
            'credit' => 'Pexels - Mikhail Nilov',
        ),
        'lab-wide' => array(
            'remote' => pexels(8533041, 1600),
            'alt'    => 'Researchers working with equipment inside a laboratory',
            'credit' => 'Pexels - Mikhail Nilov',
        ),
        'consult' => array(
            'remote' => pexels(8460100, 900),
            'alt'    => 'Clinician examining a male patient with a stethoscope',
            'credit' => 'Pexels - Los Muertos Crew',
        ),
        'microscope' => array(
            'remote' => pexels(5452190, 900),
            'alt'    => 'Medical professionals discussing results together',
            'credit' => 'Pexels - Tima Miroshnichenko',
        ),
        'screening' => array(
            'remote' => pexels(954583, 900),
            'alt'    => 'Scientist using a pipette to place a drop into a sample tube',
            'credit' => 'Pexels - Martin Lopez',
        ),
        'paperwork' => array(
            'remote' => pexels(8729721, 900),
            'alt'    => 'Man seated at a table signing a document',
            'credit' => 'Pexels - Mikhail Nilov',
        ),
        'handshake' => array(
            'remote' => pexels(8428059, 900),
            'alt'    => 'Two people shaking hands across an office table after agreeing terms',
            'credit' => 'Pexels - Kampus Production',
        ),
        'office' => array(
            'remote' => pexels(8730850, 900),
            'alt'    => 'Man working at a desk in a quiet modern office',
            'credit' => 'Pexels - Mikhail Nilov',
        ),
        'team' => array(
            'remote' => pexels(5452190, 900),
            'alt'    => 'Medical professionals talking together in a clinical setting',
            'credit' => 'Pexels - Tima Miroshnichenko',
        ),
        'nairobi' => array(
            'remote' => pexels(29069344, 900),
            'alt'    => 'Skyline view of the Nairobi cityscape in daytime',
            'credit' => 'Pexels',
        ),
        'payment' => array(
            'remote' => pexels(6694864, 900),
            'alt'    => 'Hand using a calculator beside cash on a wooden table',
            'credit' => 'Pexels - Tima Miroshnichenko',
        ),
        'support' => array(
            'remote' => pexels(8428080, 900),
            'alt'    => 'Two people talking across a desk in an office',
            'credit' => 'Pexels - Kampus Production',
        ),

        // --- Category cards --------------------------------------------------
        'cat-standard' => array(
            'remote' => pexels(6129444, 900),
            'alt'    => 'Doctor speaking with a patient during a routine health check',
            'credit' => 'Pexels - RDNE Stock project',
        ),
        'cat-verified' => array(
            'remote' => pexels(7579831, 900),
            'alt'    => 'Clinician reviewing results with a patient',
            'credit' => 'Pexels - Tima Miroshnichenko',
        ),
        'cat-premium' => array(
            'remote' => pexels(954583, 900),
            'alt'    => 'Scientist using a pipette to place a drop into a test tube',
            'credit' => 'Pexels - Martin Lopez',
        ),
        'cat-elite' => array(
            'remote' => pexels(4040557, 900),
            'alt'    => 'Gloved hand holding two laboratory sample tubes',
            'credit' => 'Pexels - Karolina Grabowska',
        ),
        'cat-directed' => array(
            'remote' => pexels(7641842, 900),
            'alt'    => 'Person signing a written contract at a desk',
            'credit' => 'Pexels - Alena Darmel',
        ),

        // --- Testimonial and team portraits ----------------------------------
        'donor-1' => array(
            'remote' => pexels(19039168, 500),
            'alt'    => 'Portrait of a man',
            'credit' => 'Pexels',
        ),
        'donor-2' => array(
            'remote' => pexels(30386124, 500),
            'alt'    => 'Portrait of a man in a red shirt',
            'credit' => 'Pexels',
        ),
        'donor-3' => array(
            'remote' => pexels(12455720, 500),
            'alt'    => 'Portrait of a smiling man',
            'credit' => 'Pexels',
        ),
        'staff-1' => array(
            'remote' => pexels(9512950, 500),
            'alt'    => 'Portrait of a man in a suit',
            'credit' => 'Pexels',
        ),
        'staff-2' => array(
            'remote' => pexels(30065817, 500),
            'alt'    => 'Professional portrait of a man',
            'credit' => 'Pexels',
        ),
        'staff-3' => array(
            'remote' => pexels(12311559, 500),
            'alt'    => 'Portrait of a man in a black suit on a plain background',
            'credit' => 'Pexels',
        ),
    );
}

/** Resolve a manifest key to a usable src, preferring a local file. */
function photo_src($key)
{
    $manifest = photo_manifest();
    if (!isset($manifest[$key])) {
        return asset('img/placeholder.svg');
    }
    foreach (array('jpg', 'jpeg', 'webp', 'png') as $ext) {
        if (is_file(BASE_PATH . '/assets/img/photos/' . $key . '.' . $ext)) {
            return asset('img/photos/' . $key . '.' . $ext);
        }
    }
    return $manifest[$key]['remote'];
}

/** Alt text from the manifest. */
function photo_alt($key, $fallback = '')
{
    $manifest = photo_manifest();
    return isset($manifest[$key]['alt']) ? $manifest[$key]['alt'] : $fallback;
}

/**
 * Render a complete <img> tag with lazy loading and a graceful fallback.
 *
 * @param string $key   manifest key
 * @param array  $opts  class, alt, width, height, eager (bool)
 */
function photo($key, array $opts = array())
{
    $class = isset($opts['class'])  ? $opts['class']  : '';
    $alt   = isset($opts['alt'])    ? $opts['alt']    : photo_alt($key);
    $w     = isset($opts['width'])  ? $opts['width']  : null;
    $h     = isset($opts['height']) ? $opts['height'] : null;
    $eager = !empty($opts['eager']);

    $html  = '<img src="' . e(photo_src($key)) . '" alt="' . e($alt) . '"';
    $html .= $class !== '' ? ' class="' . e($class) . '"' : '';
    $html .= $w ? ' width="' . (int) $w . '"' : '';
    $html .= $h ? ' height="' . (int) $h . '"' : '';
    $html .= $eager ? ' loading="eager" fetchpriority="high"' : ' loading="lazy"';
    $html .= ' decoding="async" data-fallback="' . e(asset('img/placeholder.svg')) . '">';
    return $html;
}
