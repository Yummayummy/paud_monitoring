<nav class="navbar navbar-dark bg-primary px-4 sticky-top">

    <span class="navbar-brand">
        Sistem Monitoring PAUD
    </span>

    <div class="text-white">
        <?= htmlspecialchars($_SESSION['nama'] ?? $_SESSION['username'] ?? ''); ?>
        <small class="opacity-75">
            (<?= htmlspecialchars($_SESSION['role'] ?? ''); ?>)
        </small>
    </div>

</nav>