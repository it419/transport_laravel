<?php
defined('BASEPATH') OR exit('No direct script access allowed');
require_once APPPATH . 'libraries/Sso_token.php';

/**
 * SSO bridge with the Laravel app (migration spec §7). The only CI3 change besides config/sso.php.
 *   sso/consume?t=...      Laravel → CI3: verify token, build admininfo like verifyUser_2, go to path
 *   sso/to_laravel?path=   CI3 → Laravel: mint a token for the logged-in user
 *   sso/logout             end of Laravel's logout chain: clear CI3 session, back to Laravel login
 *   sso/logout_everywhere  start of a CI3 logout: clear CI3 session, then Laravel's sso/logout
 */
class Sso extends CI_Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->config->load('sso', TRUE);
    }

    public function consume()
    {
        try {
            $claims = Sso_token::verify((string) $this->input->get('t'), $this->secret(), 'legacy', time());
        } catch (Exception $e) {
            log_message('error', 'SSO consume rejected: ' . $e->getMessage());
            redirect('adminlogin');
            return;
        }

        // Single use, shared with Laravel: lv_sso_nonces.nonce is UNIQUE.
        $this->db->query(
            'INSERT IGNORE INTO `lv_sso_nonces` (`nonce`, `staff_id`, `audience`, `expires_at`, `created_at`) VALUES (?, ?, ?, ?, NOW())',
            array($claims['nonce'], $claims['sid'], 'legacy', $claims['exp'])
        );
        if ($this->db->affected_rows() !== 1) {
            log_message('error', 'SSO consume rejected: nonce_reused (staff ' . (int) $claims['sid'] . ')');
            redirect('adminlogin');
            return;
        }

        $staff = $this->db->query(
            'SELECT `staff_id`, `first_name`, `last_name`, `username`, `email_id`, `filename`, `last_login`, `role_id`, `status` FROM `staff` WHERE `staff_id` = ?',
            array($claims['sid'])
        )->row();
        if (!$staff) {
            log_message('error', 'SSO consume rejected: unknown_staff ' . (int) $claims['sid']);
            redirect('adminlogin');
            return;
        }
        // Same rule as the Laravel login: only active staff (status 1) may sign in.
        if ((int) $staff->status !== 1) {
            log_message('error', 'SSO consume rejected: inactive_staff ' . (int) $claims['sid']);
            redirect('adminlogin');
            return;
        }
        $role = $this->db->query('SELECT id, slug FROM `roles` WHERE id = ?', array($staff->role_id))->row();

        $admininfo = Sso_token::build_admininfo($staff, $role);

        $this->session->sess_regenerate(TRUE);
        $this->session->set_userdata('admininfo', $admininfo);
        $this->session->unset_userdata('login_as_admin');

        if ($claims['path'] !== '') {
            redirect($claims['path']);
        } elseif ($admininfo['role_id'] == 1) {
            redirect('admindashboard');
        } else {
            redirect('staffdashboard');
        }
    }

    public function to_laravel()
    {
        $admininfo = $this->session->userdata('admininfo');
        if (empty($admininfo['logged_in']) || empty($admininfo['staff_id'])) {
            redirect('adminlogin');
            return;
        }

        $path = (string) $this->input->get('path');
        if (!Sso_token::is_safe_path($path)) {
            show_error('Invalid path.', 400);
            return;
        }

        $token = Sso_token::mint((int) $admininfo['staff_id'], $path, 'laravel', $this->secret(), time());
        redirect($this->laravel_url() . 'sso/consume?t=' . rawurlencode($token));
    }

    public function logout()
    {
        $this->session->unset_userdata('admininfo');
        $this->session->unset_userdata('login_as_admin');
        redirect($this->laravel_url() . 'login');
    }

    /**
     * Logout started in CI3 (optional hook, see README): clear the CI3 session, then let Laravel clear
     * its own; Laravel's sso/logout ends on the CI3 login page.
     */
    public function logout_everywhere()
    {
        $this->session->unset_userdata('admininfo');
        $this->session->unset_userdata('login_as_admin');
        redirect($this->laravel_url() . 'sso/logout');
    }

    private function secret()
    {
        $secret = (string) $this->config->item('sso_secret', 'sso');
        if (strlen($secret) < 32) {
            log_message('error', 'SSO: sso_secret is missing or shorter than 32 characters');
            show_error('Single sign-on is not configured.', 500);
        }
        return $secret;
    }

    private function laravel_url()
    {
        return rtrim((string) $this->config->item('sso_laravel_url', 'sso'), '/') . '/';
    }
}
