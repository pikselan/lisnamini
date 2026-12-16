<?php
/**
 * Controller autentikasi web: login (dengan dropdown subsistem), logout, ganti instansi.
 */
class AuthController
{
    public function login(string $method): void
    {
        // Sudah login -> langsung ke dashboard
        if (Auth::check()) {
            redirect(url('dashboard'));
        }

        $instansiList = $this->availableInstansi();
        $error = null;
        $selectedInstansi = (int) ($_POST['instansi_id'] ?? $_GET['instansi'] ?? 0);
        $email = trim((string) ($_POST['email'] ?? ''));

        if ($method === 'POST') {
            Csrf::requireValid();

            $password = (string) ($_POST['password'] ?? '');
            if ($email === '' || $password === '') {
                $error = 'Email dan password wajib diisi.';
            } elseif ($selectedInstansi <= 0) {
                $error = 'Pilih subsistem/instansi terlebih dahulu.';
            } else {
                $user = Auth::attempt($email, $password, $selectedInstansi);
                if ($user === null) {
                    $error = 'Email, password, atau pilihan subsistem tidak sesuai / tidak memiliki akses.';
                    usleep(300000);
                } else {
                    Auth::login($user);
                    Audit::log('auth.login', 'users', (string) $user['id'], ['instansi' => $user['instansi']['kode']], $user);

                    // Coba lanjut ke halaman yang tadi diminta (jika route valid)
                    $next = $_SESSION['_after_login'] ?? null;
                    unset($_SESSION['_after_login']);
                    if (is_string($next) && $this->isSafeRedirect($next)) {
                        redirect($next);
                    }
                    redirect(url('dashboard'));
                }
            }
        }

        View::render('auth/login', [
            'title'            => 'Masuk',
            'instansiList'     => $instansiList,
            'error'            => $error,
            'email'            => $email,
            'selectedInstansi' => $selectedInstansi,
        ], 'layout/auth');
    }

    public function logout(): void
    {
        if (Auth::check()) {
            Audit::log('auth.logout', 'users', (string) Auth::id());
        }
        Auth::logout();
        session_start();
        flash('success', 'Anda telah keluar dari aplikasi.');
        redirect(url('login'));
    }

    public function switchInstansi(): void
    {
        Auth::requireLogin();
        Csrf::requireValid();
        $inst = Instansi::find((int) ($_POST['instansi_id'] ?? 0));
        if ($inst && Auth::setInstansi($inst)) {
            Audit::log('auth.switch_instansi', 'instansi', (string) $inst['id'], ['kode' => $inst['kode']]);
            flash('success', 'Subsistem aktif diganti ke ' . $inst['nama'] . '.');
        } else {
            flash('danger', 'Anda tidak memiliki akses ke subsistem tersebut.');
        }
        $back = (string) ($_POST['back'] ?? '');
        redirect($this->isSafeRedirect($back) ? $back : url('dashboard'));
    }

    /**
     * Daftar instansi aktif untuk dropdown login.
     * @return array<int, array{id:int,kode:string,nama:string,jenis:string}>
     */
    private function availableInstansi(): array
    {
        try {
            $rows = Instansi::all(true);
        } catch (Throwable $e) {
            // Database belum terpasang: arahkan ke halaman instalasi
            if (strpos($e->getMessage(), 'database') !== false || strpos($e->getMessage(), 'Table') !== false) {
                redirect('install.php');
            }
            throw $e;
        }
        return $rows;
    }

    private function isSafeRedirect(string $url): bool
    {
        if ($url === '' || stripos($url, 'http://') === 0 || stripos($url, 'https://') === 0 || strpos($url, '//') === 0) {
            return false;
        }
        return strpos($url, 'index.php?') === 0;
    }
}
