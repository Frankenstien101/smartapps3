<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function all_site_codes(): array {
    return ['DVO','KOR','BXU','CDO','OZA','ZAM'];
}

function normalize_site_codes($siteValue): array {
    if (is_array($siteValue)) {
        $rawSites = $siteValue;
    } else {
        $rawSites = preg_split('/[,|]/', (string)$siteValue) ?: [];
    }
    $sites = [];
    foreach ($rawSites as $site) {
        $site = strtoupper(trim((string)$site));
        if ($site === 'ALL') {
            foreach (all_site_codes() as $fullSite) {
                if (!in_array($fullSite, $sites, true)) {
                    $sites[] = $fullSite;
                }
            }
            continue;
        }
        if ($site !== '' && in_array($site, all_site_codes(), true) && !in_array($site, $sites, true)) {
            $sites[] = $site;
        }
    }
    return $sites;
}

function has_all_site_access($siteValue): bool {
    if (is_array($siteValue)) {
        foreach ($siteValue as $site) {
            if (strtoupper(trim((string)$site)) === 'ALL') {
                return true;
            }
        }
        return false;
    }
    return stripos(',' . strtoupper((string)$siteValue) . ',', ',ALL,') !== false;
}

function sync_current_user_sites(): void {
    if (!isset($_SESSION['user']) || !is_array($_SESSION['user'])) {
        return;
    }
    $rawSiteValue = $_SESSION['user']['site'] ?? '';
    $sites = normalize_site_codes($rawSiteValue);
    $_SESSION['user']['site'] = has_all_site_access($rawSiteValue) ? 'ALL' : implode(',', $sites);
    $_SESSION['user']['site_access'] = $sites;
    $_SESSION['user']['all_sites'] = has_all_site_access($rawSiteValue);
    if (!isset($_SESSION['active_site']) || !in_array($_SESSION['active_site'], $sites, true)) {
        $_SESSION['active_site'] = $sites[0] ?? '';
    }
}

function current_user() {
    sync_current_user_sites();
    return $_SESSION['user'] ?? null;
}

function current_user_sites(): array {
    $user = current_user();
    return $user['site_access'] ?? [];
}

function current_user_site(): string {
    $sites = current_user_sites();
    $active = strtoupper(trim((string)($_SESSION['active_site'] ?? '')));
    if ($active !== '' && in_array($active, $sites, true)) {
        return $active;
    }
    return $sites[0] ?? '';
}

function can_access_site(string $site): bool {
    return in_array(strtoupper(trim($site)), current_user_sites(), true);
}

function refresh_session_user(PDO $pdo): void {
    if (!isset($_SESSION['user']['id'])) {
        return;
    }
    try {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$_SESSION['user']['id']]);
        $freshUser = $stmt->fetch();
        if ($freshUser) {
            $_SESSION['user'] = $freshUser;
            sync_current_user_sites();
        }
    } catch (Throwable $e) {
        sync_current_user_sites();
    }
}

function handle_active_site_switch(): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['set_active_site'])) {
        sync_current_user_sites();
        return;
    }
    $targetSite = strtoupper(trim((string)($_POST['active_site'] ?? '')));
    $allowedSites = current_user_sites();
    if ($targetSite !== '' && in_array($targetSite, $allowedSites, true)) {
        $_SESSION['active_site'] = $targetSite;
    }
    $redirect = trim((string)($_POST['redirect_to'] ?? 'dashboard.php'));
    if ($redirect === '' || preg_match('/^https?:/i', $redirect)) {
        $redirect = 'dashboard.php';
    }
    header('Location: ' . $redirect);
    exit;
}

function require_login() {
    if (!isset($_SESSION['user'])) {
        header('Location: login.php');
        exit;
    }
    sync_current_user_sites();
    handle_active_site_switch();
}

function require_admin() {
    require_login();
    if (($_SESSION['user']['role'] ?? '') !== 'admin') {
        header('Location: dashboard.php');
        exit;
    }
}

function require_finance_or_admin() {
    require_login();
    $role = $_SESSION['user']['role'] ?? '';
    if (!in_array($role, ['finance', 'admin'], true)) {
        header('Location: dashboard.php');
        exit;
    }
}

function is_admin() {
    return (current_user()['role'] ?? '') === 'admin';
}

function is_finance() {
    return (current_user()['role'] ?? '') === 'finance';
}
