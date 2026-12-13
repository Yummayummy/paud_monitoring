<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Login - PAUD Latansa</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">

    <style>
        * { font-family: 'Poppins', sans-serif; box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }

        body {
            display: flex;
            align-items: center;
            justify-content: center;
            background: #F3F4F6;
        }

        .login-wrapper {
            display: flex;
            width: 100%;
            max-width: 900px;
            min-height: 560px;
            background: #fff;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: 0 25px 60px rgba(0,0,0,.15);
        }

        /* ===== PANEL KIRI - Branding ===== */
        .login-brand {
            flex: 1;
            background: linear-gradient(160deg, #1E2875 0%, #2E3AA8 55%, #4A5FE8 100%);
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px;
            text-align: center;
        }

        /* pola dekoratif berulang biar background tidak polos */
        .login-brand::before {
            content: "";
            position: absolute;
            inset: 0;
            background-image:
                radial-gradient(circle at 20% 20%, rgba(255,255,255,.08) 0, transparent 40%),
                radial-gradient(circle at 85% 15%, rgba(255,201,13,.18) 0, transparent 35%),
                radial-gradient(circle at 80% 85%, rgba(255,255,255,.07) 0, transparent 40%),
                radial-gradient(circle at 10% 80%, rgba(255,201,13,.12) 0, transparent 35%);
        }

        .login-brand .star {
            position: absolute;
            color: rgba(255,255,255,.35);
            font-size: 16px;
        }

        .login-logo-wrap {
            position: relative;
            z-index: 2;
            width: 130px;
            height: 130px;
            background: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-bottom: 22px;
            box-shadow: 0 15px 35px rgba(0,0,0,.25);
        }

        .login-logo-wrap img {
            width: 92px;
            height: 92px;
            object-fit: contain;
        }

        .brand-title {
            position: relative;
            z-index: 2;
            color: #fff;
            font-weight: 800;
            font-size: 26px;
            margin-bottom: 8px;
        }

        .brand-tagline {
            position: relative;
            z-index: 2;
            color: rgba(255,255,255,.8);
            font-size: 14px;
            max-width: 260px;
            line-height: 1.6;
        }

        .brand-badge {
            position: relative;
            z-index: 2;
            margin-top: 26px;
            display: inline-flex;
            gap: 8px;
            background: rgba(255,255,255,.12);
            border: 1px solid rgba(255,255,255,.25);
            padding: 8px 18px;
            border-radius: 50px;
            color: #FFC90D;
            font-size: 12.5px;
            font-weight: 600;
            letter-spacing: .5px;
        }

        /* ===== PANEL KANAN - Form ===== */
        .login-form-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 45px;
        }

        .login-form-inner { width: 100%; max-width: 320px; }

        .login-title { font-weight: 800; font-size: 22px; color: #1E2875; margin-bottom: 4px; }
        .login-subtitle { font-size: 13.5px; color: #6B7280; margin-bottom: 26px; }

        .input-group-custom { position: relative; margin-bottom: 18px; text-align: left; }
        .input-group-custom label { font-size: 13px; font-weight: 600; color: #374151; margin-bottom: 6px; display: block; }
        .input-group-custom .icon { position: absolute; left: 14px; top: 41px; color: #9CA3AF; }

        .input-group-custom input {
            padding-left: 40px;
            height: 46px;
            border-radius: 12px;
            border: 1.5px solid #E5E7EB;
            background: #F9FAFB;
            transition: border-color .2s, background .2s;
        }
        .input-group-custom input:focus {
            border-color: #2E3AA8;
            background: #fff;
            box-shadow: 0 0 0 3px rgba(46,58,168,.12);
        }

        .toggle-eye { position: absolute; right: 14px; top: 41px; color: #9CA3AF; cursor: pointer; background: none; border: none; }

        .btn-login {
            width: 100%;
            height: 48px;
            border: none;
            border-radius: 12px;
            font-weight: 700;
            font-size: 15px;
            color: #1E2875;
            background: linear-gradient(135deg, #FFC90D, #FFB800);
            transition: transform .15s ease, box-shadow .15s ease;
        }
        .btn-login:hover { transform: translateY(-2px); box-shadow: 0 10px 20px rgba(255,201,13,.35); }

        .lupa-link { display: inline-block; margin-top: 18px; font-size: 13.5px; font-weight: 600; color: #2E3AA8; text-decoration: none; }
        .lupa-link:hover { text-decoration: underline; }

        .footer-note { margin-top: 24px; font-size: 11.5px; color: #9CA3AF; text-align: center; }

        @media (max-width: 767px) {
            .login-brand { display: none; }
            .login-wrapper { max-width: 400px; }
        }
    </style>
</head>
<body>

<div class="login-wrapper">

    <!-- PANEL KIRI: LOGO & BRANDING -->
    <div class="login-brand">

        <div class="login-logo-wrap">
            <img src="../assets/img/paud-logo.png"
                 alt="Logo PAUD Latansa"
                 onerror="this.onerror=null; this.src=''; this.outerHTML='<i class=\'bi bi-mortarboard-fill\' style=\'font-size:52px;color:#2E3AA8;\'></i>';">
        </div>

        <div class="brand-title">PAUD Latansa</div>

        <div class="brand-tagline">
            Sistem Monitoring Perkembangan Anak Usia Dini 
        </div>

        <div class="brand-badge">
            <i class="bi bi-heart-fill"></i> SEHAT &nbsp;&middot;&nbsp; CERDAS &nbsp;&middot;&nbsp; CERIA
        </div>

    </div>

    <!-- PANEL KANAN: FORM LOGIN -->
    <div class="login-form-panel">
        <div class="login-form-inner">

            <div class="login-title">Selamat Datang </div>
            <div class="login-subtitle">Masuk untuk melanjutkan ke akun Anda</div>

            <form method="POST" action="process_login.php">

                <div class="input-group-custom">
                    <label>Username</label>
                    <i class="bi bi-person icon"></i>
                    <input type="text" name="username" class="form-control" placeholder="Masukkan username" required>
                </div>

                <div class="input-group-custom">
                    <label>Password</label>
                    <i class="bi bi-lock icon"></i>
                    <input type="password" name="password" id="password" class="form-control" placeholder="Masukkan password" required>
                    <button type="button" class="toggle-eye" onclick="togglePassword()">
                        <i class="bi bi-eye" id="toggleIcon"></i>
                    </button>
                </div>

                <button type="submit" class="btn-login">Masuk</button>

                <div class="text-center">
                    <a href="lupa_password.php" class="lupa-link">Lupa Password?</a>
                </div>

            </form>

            <div class="footer-note">
                &copy; <?= date('Y'); ?> PAUD Latansa
            </div>

        </div>
    </div>

</div>

<script>
function togglePassword() {
    const input = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('bi-eye-slash', 'bi-eye');
    }
}
</script>

</body>
</html>