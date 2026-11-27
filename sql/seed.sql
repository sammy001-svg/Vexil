-- ===========================================================================
--  VEXIL - seed data (donor categories + default settings)
--  Safe to re-run: uses INSERT IGNORE / ON DUPLICATE KEY UPDATE.
-- ===========================================================================
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Donor categories. price_cents = compensation per approved collection.
-- `requirements` and `benefits` are one bullet per line.
-- ---------------------------------------------------------------------------
INSERT INTO `categories`
  (`slug`,`name`,`tagline`,`description`,`price_cents`,`screening_level`,`monthly_cap`,`requirements`,`benefits`,`photo_key`,`is_featured`,`is_active`,`sort_order`)
VALUES
(
 'standard',
 'Standard Donor',
 'Entry tier for first-time donors who meet our baseline health criteria.',
 'The Standard programme is where most donors begin. You complete a general health questionnaire, a basic infectious-disease panel and a semen quality assessment. Compensation is paid per approved collection, and you may move up to a higher tier once you have completed three approved sessions.',
 20000,
 'Baseline health panel',
 8,
 'Male, 18 to 39 years of age\nGovernment-issued photo identification\nNo tobacco use in the last 6 months\nBody mass index between 18 and 32\nAble to attend the Nairobi collection suite on scheduled dates',
 'USD 200 per approved collection\nFree baseline health and fertility screening\nResults of your semen analysis shared with you\nTransport reimbursement within Nairobi',
 'cat-standard',
 0,1,10
),
(
 'verified',
 'Verified Donor',
 'Identity, education and extended laboratory verification completed.',
 'Verified donors have passed an extended infectious-disease panel, formal identity verification and a documented three-generation family health history. This is the most requested tier among recipient families and sessions are scheduled on a predictable monthly cycle.',
 40000,
 'Extended panel + identity verification',
 8,
 'Male, 18 to 38 years of age\nCompleted Standard tier or equivalent documentation\nVerified national ID or passport\nExtended infectious-disease panel clearance\nThree-generation family health history',
 'USD 400 per approved collection\nPriority scheduling on the monthly calendar\nFull laboratory report issued to you\nTransport and meal reimbursement\nAnnual health review at no cost',
 'cat-verified',
 0,1,20
),
(
 'premium',
 'Premium Donor',
 'Genetic carrier screening across more than 280 inherited conditions.',
 'The Premium programme adds expanded genetic carrier screening, karyotype analysis and verification of academic credentials. Premium donors are matched with recipient families seeking documented genetic and educational profiles, and are compensated at a significantly higher per-session rate.',
 75000,
 'Expanded genetic carrier screening',
 10,
 'Male, 18 to 35 years of age\nCompleted post-secondary education (transcripts verified)\nExpanded genetic carrier screening clearance\nNormal karyotype analysis\nSemen parameters above the Vexil Premium threshold\nCommitment to a minimum of six collection sessions',
 'USD 750 per approved collection\nGenetic carrier screening worth over USD 1,200 at no cost\nKaryotype and hormone panel included\nDedicated donor coordinator\nQuarterly performance bonus eligibility',
 'cat-premium',
 1,1,30
),
(
 'elite',
 'Elite Donor',
 'Full genomic profile, documented achievement record and media profile.',
 'Elite is our highest open-enrolment tier. In addition to all Premium screening, Elite donors complete whole-exome sequencing, a cognitive and personality assessment, and build a media profile containing a written biography, a childhood photograph set and an audio interview. Elite donors are compensated at the top of the market.',
 120000,
 'Whole-exome sequencing + media profile',
 10,
 'Male, 18 to 34 years of age\nCompleted or enrolled in a degree programme\nWhole-exome sequencing clearance\nCognitive and personality assessment completed\nWritten biography, photo set and recorded audio interview\nHeight 175 cm or above\nCommitment to a minimum of ten collection sessions',
 'USD 1,200 per approved collection\nWhole-exome sequencing at no cost\nProfessional profile photography and audio production\nNamed donor coordinator and priority calendar access\nCompletion bonus on the tenth approved session',
 'cat-elite',
 0,1,40
),
(
 'directed',
 'Directed / Exclusive Donor',
 'Contracted exclusively to one recipient family, with legal review.',
 'A Directed arrangement reserves your donations for a single recipient family under a written contract reviewed by independent counsel in both the United States and Kenya. Availability is limited and placement depends on recipient demand, so this tier operates on a waiting list.',
 200000,
 'Full Elite screening + legal review',
 6,
 'Approved Premium or Elite donor in good standing\nIndependent legal counsel consultation completed\nSigned exclusivity agreement for the contract term\nAvailability for a 12-month scheduled programme\nWillingness to complete an extended psychosocial assessment',
 'USD 2,000 per approved collection\nIndependent legal counsel paid for by Vexil\nGuaranteed minimum number of contracted sessions\nExclusivity retainer paid at contract signing\nAll screening and travel costs covered',
 'cat-directed',
 0,1,50
)
ON DUPLICATE KEY UPDATE
  `name`            = VALUES(`name`),
  `tagline`         = VALUES(`tagline`),
  `description`     = VALUES(`description`),
  `price_cents`     = VALUES(`price_cents`),
  `screening_level` = VALUES(`screening_level`),
  `monthly_cap`     = VALUES(`monthly_cap`),
  `requirements`    = VALUES(`requirements`),
  `benefits`        = VALUES(`benefits`),
  `photo_key`       = VALUES(`photo_key`),
  `is_featured`     = VALUES(`is_featured`),
  `sort_order`      = VALUES(`sort_order`);

-- ---------------------------------------------------------------------------
-- Settings
-- ---------------------------------------------------------------------------
INSERT INTO `settings` (`skey`,`sval`) VALUES
  ('site_name',            'Vexil'),
  ('site_tagline',         'Donor compensation programmes for men'),
  ('contact_email',        'donors@vexil.com'),
  ('contact_phone_us',     '+1 (202) 555-0147'),
  ('contact_phone_ke',     '+254 20 555 0147'),
  ('address_us',           '1201 K Street NW, Suite 420, Washington, DC 20005, United States'),
  ('address_ke',           'Vexil Andrology Suite, Riverside Drive, Westlands, Nairobi, Kenya'),
  ('collection_facility',  'Vexil Andrology Suite'),
  ('collection_city',      'Nairobi'),
  ('collection_country',   'Kenya'),
  ('session_instructions', 'Abstain from ejaculation for 48 to 72 hours before your session. Avoid alcohol for 48 hours. Arrive 20 minutes early with your photo identification and drink water on the morning of your appointment.'),
  ('applications_open',    '1'),
  ('min_payout_cents',     '5000'),
  ('registrations_open',   '1')
ON DUPLICATE KEY UPDATE `sval` = VALUES(`sval`);