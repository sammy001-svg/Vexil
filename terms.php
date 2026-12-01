<?php
require_once __DIR__ . '/includes/bootstrap.php';

$pageTitle       = 'Donor Terms';
$pageDescription = 'The terms that apply to donors enrolled in a Vexil compensated donation '
                 . 'programme.';

require_once __DIR__ . '/includes/header.php';
?>

<section class="page-head">
  <div class="wrap">
    <div class="crumbs"><a href="<?= e(url('index.php')) ?>">Home</a><span>/</span>Donor terms</div>
    <h1>Donor terms</h1>
    <p>Last reviewed <?= e(date('j F Y')) ?>. These terms apply to everyone who registers on this
       site and to everyone enrolled in a Vexil donation programme.</p>
  </div>
</section>

<section class="section">
  <div class="wrap wrap--narrow">

    <div class="callout mb-2">
      <strong>This is a template.</strong> Donor agreements carry real legal consequences for
      parentage, consent and compensation. Have these terms drafted or reviewed by counsel
      qualified in both United States and Kenyan law before enrolling any donor.
    </div>

    <h2>1. Eligibility</h2>
    <p>You must be male, at least <?= (int) MIN_DONOR_AGE ?> years old and no older than
       <?= (int) MAX_DONOR_AGE ?>, legally able to enter into a contract, and able to attend
       collection sessions at our Nairobi suite. Each category carries further requirements,
       published on the categories page.</p>

    <h2>2. Accuracy of your application</h2>
    <p>You must answer every question on the application honestly and completely, including
       medical and family history. A material inaccuracy entitles Vexil to end your enrolment
       immediately and to withhold compensation for any session affected by it.</p>

    <h2>3. Compensation</h2>
    <ul>
      <li>Compensation is paid at the published rate for your category, per approved collection.</li>
      <li>Compensation is credited as a pending balance when a session is scheduled.</li>
      <li>It becomes available only after the session has been attended and the sample has passed
          laboratory assessment.</li>
      <li>A session you do not attend, or a sample that fails assessment, does not attract
          compensation, and the pending credit for it is cancelled.</li>
      <li>Rates may change. A change never reduces compensation already credited to you.</li>
      <li>The minimum withdrawal is <?= e(money((int) setting('min_payout_cents', 5000))) ?>.</li>
      <li>You are responsible for any tax due on your compensation in your country of residence.</li>
    </ul>

    <h2>4. Collection sessions</h2>
    <p>Session dates are set by Vexil coordinators. You will be notified by email and on your
       dashboard. If you cannot attend, tell your coordinator at least 48 hours in advance and the
       session will be rescheduled. Repeatedly missing sessions without notice may end your
       enrolment.</p>
    <p>You must follow the preparation instructions issued for each session. Attending without
       having followed them may mean the sample cannot be used.</p>

    <h2>5. Screening and consent</h2>
    <p>Enrolment requires your written, informed consent to the screening set out for your category.
       Screening is paid for by Vexil, and the results are provided to you. If screening reveals a
       condition requiring medical attention, we will tell you and direct you to appropriate care.</p>

    <h2>6. Parentage and anonymity</h2>
    <p>Under the standard programmes, you relinquish all parental rights and responsibilities in
       respect of any child conceived from your donation, and you accept that you have no right to
       information about recipients or resulting children. Directed arrangements are contracted
       separately, with independent legal advice paid for by Vexil.</p>

    <h2>7. Withdrawal from the programme</h2>
    <p>You may withdraw at any time by notifying your coordinator. Compensation already earned for
       completed sessions remains payable to you. Samples already released to a recipient cannot be
       recalled.</p>

    <h2>8. Your account</h2>
    <p>Keep your username and password confidential. You are responsible for activity on your
       account. Tell us immediately if you believe someone else has access to it. Vexil will never
       ask for your password or your M-Pesa PIN, and the only payment we will ever request is the
       registration fee described in clause 3A, paid through the M-Pesa prompt on your own
       handset.</p>

    <h2>3A. Registration fee</h2>
    <ul>
      <li>Each donor package carries a one-off registration fee. The amount for the package you
          choose is shown to you during the application, and again before you pay. No payment is
          taken until you confirm it on your own handset.</li>
      <li>The fee is charged in Kenyan shillings through M-Pesa. Donor compensation is separate
          and is paid to you in US dollars.</li>
      <li>The fee covers processing and verification of your application and your initial
          screening appointment.</li>
      <li><strong>The fee does not buy or guarantee acceptance.</strong> Applications are assessed
          on clinical criteria alone, and paying the fee does not make approval more likely.</li>
      <li>If your application is declined on grounds that were already apparent from the
          information you gave us before paying, the fee is refunded in full.</li>
      <li>The fee is not refundable once screening has been carried out, or where an application
          is declined because of a material inaccuracy in what you told us.</li>
      <li>Vexil may waive the fee at its discretion.</li>
    </ul>

    <h2>9. Suspension</h2>
    <p>We may suspend or close an account that is used fraudulently, that contains materially false
       information, or that is used to harass our staff or other donors.</p>

    <h2>10. Limitation</h2>
    <p>Nothing in these terms limits liability for death or personal injury caused by negligence,
       for fraud, or for anything else that cannot lawfully be limited.</p>

    <h2>11. Governing law</h2>
    <p>These terms are governed by the laws of the United States jurisdiction in which
       <?= e(APP_LEGAL_NAME) ?> is incorporated. Clinical activity carried out at our Nairobi suite
       is additionally subject to Kenyan law and to the requirements of the Kenyan health
       authorities.</p>

    <div class="card card--alt mt-3">
      <h3>Questions before you apply</h3>
      <p>If any part of these terms is unclear, ask us before you submit an application.</p>
      <div class="btn-row">
        <a class="btn btn--outline btn--sm" href="<?= e(url('contact.php')) ?>">Contact donor services</a>
        <a class="btn btn--sm" href="<?= e(url('register.php')) ?>">Register</a>
      </div>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
