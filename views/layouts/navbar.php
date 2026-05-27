<nav class="bg-gray-800 border-b border-gray-700 px-4 py-3">
    <div class="container-fluid d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3">
            <a href="<?= BASE_PATH ?>/index.php" class="text-emerald-400 fw-bold text-decoration-none" style="font-size: 1.2rem;">
                <i class="fas fa-store me-2"></i><?= APP_NAME ?>
            </a>
            <span class="badge bg-emerald-600" id="liveClock"></span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="text-gray-300">
                <i class="fas fa-user me-1"></i>
                <?= $_SESSION['user_fullname'] ?? '' ?>
                <span class="badge bg-<?= $_SESSION['user_role_level'] >= 4 ? 'danger' : ($_SESSION['user_role_level'] >= 3 ? 'warning' : ($_SESSION['user_role_level'] >= 2 ? 'primary' : 'info')) ?> ms-1">
                    <?= $_SESSION['user_role'] ?? '' ?>
                </span>
            </span>
            <a href="<?= BASE_PATH ?>/api/auth/logout" class="btn btn-sm btn-outline-danger" onclick="event.preventDefault(); document.getElementById('logoutForm').submit();">
                <i class="fas fa-sign-out-alt me-1"></i>Logout
            </a>
            <form id="logoutForm" action="<?= BASE_PATH ?>/api/auth/logout" method="POST" style="display:none;">
                <input type="hidden" name="csrf_token" value="<?= \App\Utils\CSRF::token() ?>">
            </form>
        </div>
    </div>
</nav>
<script>
function updateClock() {
    const now = new Date();
    document.getElementById('liveClock').textContent = now.toLocaleTimeString('en-NG', { hour12: true });
}
setInterval(updateClock, 1000);
updateClock();
</script>
