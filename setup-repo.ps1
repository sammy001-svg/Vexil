<#
    VEXIL - create the git repository and push it to GitHub.

    Run it from this folder:

        powershell -NoProfile -ExecutionPolicy Bypass -File .\setup-repo.ps1

    Pushing to a repository you have ALREADY created:

        powershell -NoProfile -ExecutionPolicy Bypass -File .\setup-repo.ps1 `
            -RemoteUrl https://github.com/YOURNAME/YOURREPO.git

    Optional arguments:
        -RemoteUrl <url>          push to this existing repo instead of creating one
        -RepoName  vexil          name of the GitHub repository to create
        -Private                  create it private instead of public
        -SkipPush                 commit locally only, do not create or push

    The script refuses to commit if includes/config.php is not being ignored,
    because that file holds the database password, the Shanfix SMS API key and
    the M-Pesa consumer secret and passkey.
#>

param(
    [string] $RemoteUrl = '',
    [string] $RepoName = 'vexil',
    [switch] $Private,
    [switch] $SkipPush
)

Set-Location -LiteralPath $PSScriptRoot

function Say      { param($m) Write-Host $m }
function Good     { param($m) Write-Host "  OK    $m" -ForegroundColor Green }
function Warn     { param($m) Write-Host "  note  $m" -ForegroundColor Yellow }
function Die      { param($m) Write-Host ""; Write-Host "STOPPED: $m" -ForegroundColor Red; Write-Host ""; exit 1 }

Say ""
Say "==========================================================="
Say "  Vexil - repository setup"
Say "==========================================================="
Say ""

# --- 1. Tooling -------------------------------------------------------------
if (-not (Get-Command git -ErrorAction SilentlyContinue)) {
    Die "git is not installed, or not on PATH. Install Git for Windows from https://git-scm.com and run this again."
}
Good ("git found: " + (git --version))

# --- 2. Sanity: are we in the right folder? ---------------------------------
if (-not (Test-Path 'includes\config.sample.php')) {
    Die "This does not look like the Vexil folder (includes\config.sample.php is missing)."
}
if (-not (Test-Path '.gitignore')) {
    Die ".gitignore is missing. Do not continue without it: your credentials would be committed."
}
Good "Vexil project folder confirmed"

# --- 3. Initialise ----------------------------------------------------------
if (Test-Path '.git') {
    Warn "A git repository already exists here. Reusing it."
} else {
    git init | Out-Null
    if ($LASTEXITCODE -ne 0) { Die "git init failed." }
    Good "Repository initialised"
}

git branch -M main 2>$null | Out-Null

# --- 4. THE IMPORTANT CHECK -------------------------------------------------
# Confirm the secret file is actually excluded before anything is staged.
Say ""
Say "Checking that secrets are excluded..."

git check-ignore -q '.env'
if ($LASTEXITCODE -ne 0) {
    if (Test-Path '.env') {
        Die ".env exists and is NOT ignored. It holds your database password, SMS API key and M-Pesa secrets. Fix .gitignore before continuing."
    }
    Warn ".env does not exist yet (nothing to leak, but check .gitignore)."
} else {
    Good ".env is ignored"
}

git check-ignore -q 'includes/config.php'
if ($LASTEXITCODE -ne 0) {
    if (Test-Path 'includes\config.php') {
        Die "includes/config.php exists and is NOT ignored. It holds your database password, SMS API key and M-Pesa secrets. Fix .gitignore before continuing."
    }
    Warn "includes/config.php does not exist yet (nothing to leak, but check .gitignore)."
} else {
    Good "includes/config.php is ignored"
}

git check-ignore -q 'storage/mpesa_token.json'
if ($LASTEXITCODE -eq 0) { Good "storage/mpesa_token.json is ignored" }

git check-ignore -q 'storage/logs/mail.log'
if ($LASTEXITCODE -eq 0) { Good "storage/logs/ contents are ignored" }

# --- 5. Stage ---------------------------------------------------------------
Say ""
Say "Staging files..."
git add -A
if ($LASTEXITCODE -ne 0) { Die "git add failed." }

# --- 6. Refuse to proceed if anything sensitive got staged ------------------
$staged = @(git diff --cached --name-only)
$banned = @(
    'includes/config.php',
    'includes/config.local.php',
    'storage/mpesa_token.json',
    '.env'
)
foreach ($b in $banned) {
    if ($staged -contains $b) {
        git reset | Out-Null
        Die "$b was staged. Nothing has been committed. Fix .gitignore and run this again."
    }
}
foreach ($f in $staged) {
    if ($f -match '(^|/)\.env(\..+)?$' -and $f -ne '.env.example') {
        git reset | Out-Null
        Die "An environment file ($f) was staged. Nothing has been committed. Fix .gitignore and run this again."
    }
    if ($f -like 'storage/logs/*' -and $f -ne 'storage/logs/.gitkeep') {
        git reset | Out-Null
        Die "A log file ($f) was staged. Logs contain donor emails and raw M-Pesa callbacks. Nothing has been committed."
    }
}
Good ("Nothing sensitive staged (" + $staged.Count + " files ready)")

# --- 7. Commit --------------------------------------------------------------
Say ""
git diff --cached --quiet
if ($LASTEXITCODE -eq 0) {
    Warn "No changes to commit; the working tree already matches the last commit."
} else {
    git commit `
        -m "Vexil donor platform" `
        -m "Public marketing site, donor portal with M-Pesa registration fees, admin panel, Shanfix SMS notifications and email." `
        -m "Co-Authored-By: Claude Opus 5 <noreply@anthropic.com>" | Out-Null
    if ($LASTEXITCODE -ne 0) { Die "git commit failed. If git asks for your identity, run: git config --global user.email ""you@example.com"" and git config --global user.name ""Your Name""" }
    Good "Commit created"
}

if ($SkipPush) {
    Say ""
    Say "Done. Committed locally; nothing pushed (-SkipPush)."
    Say ""
    exit 0
}

# --- 8. GitHub --------------------------------------------------------------
Say ""
Say "Publishing to GitHub..."

# 8a. An explicit remote URL was given: no GitHub CLI needed at all.
if ($RemoteUrl -ne '') {
    $already = @(git remote)
    if ($already -contains 'origin') {
        $current = (git remote get-url origin)
        if ($current -ne $RemoteUrl) {
            Warn "origin was $current - repointing it at $RemoteUrl"
            git remote set-url origin $RemoteUrl
        } else {
            Good "origin already set to $RemoteUrl"
        }
    } else {
        git remote add origin $RemoteUrl
        if ($LASTEXITCODE -ne 0) { Die "Could not add the remote. Check the URL." }
        Good "origin added: $RemoteUrl"
    }

    Say ""
    Say "Pushing to main..."
    git push -u origin main
    if ($LASTEXITCODE -ne 0) {
        Say ""
        Warn "The push was rejected."
        Say "  If the repo already has commits (a README, say), pull them in first:"
        Say "      git pull --rebase origin main"
        Say "      git push -u origin main"
        Say ""
        Say "  If it asked for credentials, use a GitHub personal access token as the"
        Say "  password, not your account password: https://github.com/settings/tokens"
        Say ""
        exit 1
    }

    Say ""
    Good "Pushed to $RemoteUrl"
    Say ""
    Say "Next:"
    Say "  - Change the admin password; the old one was shared in plain text."
    Say "  - Keep includes/config.php out of the repo. It is ignored; leave it that way."
    Say ""
    exit 0
}

if (-not (Get-Command gh -ErrorAction SilentlyContinue)) {
    Say ""
    Warn "The GitHub CLI (gh) is not installed, so the repo cannot be created automatically."
    Say ""
    Say "  Either install it:   https://cli.github.com"
    Say "  Then re-run this script."
    Say ""
    Say "  Or create the repository yourself on github.com and run:"
    Say "      git remote add origin https://github.com/<you>/$RepoName.git"
    Say "      git push -u origin main"
    Say ""
    exit 0
}

gh auth status 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) {
    Say ""
    Warn "You are not signed in to the GitHub CLI."
    Say "  Run:  gh auth login"
    Say "  Then re-run this script."
    Say ""
    exit 0
}
Good "GitHub CLI is signed in"

$visibility = '--public'
if ($Private) { $visibility = '--private' }

$existing = @(git remote)
if ($existing -contains 'origin') {
    Warn "An 'origin' remote already exists; pushing to it instead of creating a new repo."
    git push -u origin main
    if ($LASTEXITCODE -ne 0) { Die "git push failed." }
} else {
    if ($visibility -eq '--public') {
        Say ""
        Warn "This repository will be PUBLIC. Anyone will be able to read the code."
        Warn "If a credential is ever committed by mistake, treat it as compromised and rotate it."
        Say ""
    }
    gh repo create $RepoName $visibility --source=. --remote=origin --push
    if ($LASTEXITCODE -ne 0) { Die "gh repo create failed. If the name is taken, re-run with -RepoName something-else" }
}

Say ""
Good "Pushed."
Say ""
gh repo view --web --json url -q .url 2>$null
Say ""
Say "Next:"
Say "  - Change the admin password; the old one was shared in plain text."
Say "  - Keep includes/config.php out of the repo. It is ignored; leave it that way."
Say ""
