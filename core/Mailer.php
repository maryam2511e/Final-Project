
<?php
/**
 * VaxCare - Email Configuration and Email Functions
 * File: core/Mailer.php
 *
 * Handles:
 * 1. Gmail SMTP configuration
 * 2. Welcome emails with temporary passwords
 * 3. Password reset emails
 */

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Load Composer autoload file
require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Create and configure the PHPMailer instance.
 *
 * @return PHPMailer
 */
function createMailer(): PHPMailer
{
    // Load private Gmail credentials
    $config = require __DIR__ . '/mail_config.php';

    $mail = new PHPMailer(true);

    // SMTP configuration
    $mail->isSMTP();
    $mail->Host       = 'smtp.gmail.com';
    $mail->SMTPAuth   = true;
    $mail->Username   = $config['username'];
    $mail->Password   = $config['password'];
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port       = 587;

    // Sender information
    $mail->setFrom($config['username'], 'VaxCare System');

    // Email format
    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';

    return $mail;
}

/**
 * Send a welcome email containing temporary login credentials.
 *
 * @param string $toEmail
 * @param string $toName
 * @param string $tempPassword
 * @param string $role
 * @param bool   $needsApproval
 * @return bool
 */
function sendWelcomeOtpEmail(
    string $toEmail,
    string $toName,
    string $tempPassword,
    string $role,
    bool $needsApproval
): bool {
    try {
        $mail = createMailer();

        $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
        $safeRole = htmlspecialchars($role, ENT_QUOTES, 'UTF-8');
        $safePassword = htmlspecialchars($tempPassword, ENT_QUOTES, 'UTF-8');

        $mail->addAddress($toEmail, $toName);

        $mail->Subject = 'Welcome to VaxCare System';

        $approvalMessage = $needsApproval
            ? '<p><strong>Account Status:</strong> Your account is pending administrator approval. You can use the system after approval.</p>'
            : '<p><strong>Account Status:</strong> Your account is ready to use.</p>';

        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px;'>
                <h2 style='color: #198754;'>Welcome to VaxCare System</h2>

                <p>Hello {$safeName},</p>

                <p>Your account has been created successfully.</p>

                {$approvalMessage}

                <h3>Your Login Information</h3>

                <p><strong>Role:</strong> {$safeRole}</p>
                <p><strong>Email:</strong> " . htmlspecialchars($toEmail, ENT_QUOTES, 'UTF-8') . "</p>
                <p><strong>Temporary Password:</strong> {$safePassword}</p>

                <p>Please log in and change your temporary password immediately.</p>

                <p>Regards,<br>VaxCare System Team</p>
            </div>
        ";

        $mail->AltBody =
            "Welcome to VaxCare System.\n"
            . "Hello {$toName},\n"
            . "Role: {$role}\n"
            . "Email: {$toEmail}\n"
            . "Temporary Password: {$tempPassword}\n"
            . ($needsApproval
                ? "Your account is pending administrator approval.\n"
                : "Your account is ready to use.\n")
            . "Please change your temporary password after logging in.";

        $mail->send();

        return true;

    } catch (Exception $e) {
        error_log('Welcome email error: ' . $e->getMessage());
        return false;
    } catch (\Throwable $e) {
        error_log('Welcome email error: ' . $e->getMessage());
        return false;
    }
}

/**
 * Send a password reset email.
 *
 * @param string $toEmail
 * @param string $toName
 * @param string $resetLink
 * @return bool
 */
function sendPasswordResetEmail(
    string $toEmail,
    string $toName,
    string $resetLink
): bool {
    try {
        $mail = createMailer();

        $safeName = htmlspecialchars($toName, ENT_QUOTES, 'UTF-8');
        $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');

        $mail->addAddress($toEmail, $toName);

        $mail->Subject = 'VaxCare Password Reset Request';

        $mail->Body = "
            <div style='font-family: Arial, sans-serif; max-width: 600px; margin: auto; padding: 20px;'>
                <h2 style='color: #198754;'>Password Reset Request</h2>

                <p>Hello {$safeName},</p>

                <p>We received a request to reset your VaxCare account password.</p>

                <p>Click the button below to reset your password:</p>

                <p style='margin: 25px 0;'>
                    <a href='{$safeLink}'
                       style='background-color: #198754; color: white; padding: 12px 20px;
                              text-decoration: none; border-radius: 5px;'>
                        Reset Password
                    </a>
                </p>

                <p>This password reset link is valid for <strong>1 hour</strong>.</p>

                <p>If you did not request a password reset, please ignore this email.</p>

                <p>Regards,<br>VaxCare System Team</p>
            </div>
        ";

        $mail->AltBody =
            "Hello {$toName},\n"
            . "We received a password reset request.\n"
            . "Open this link to reset your password: {$resetLink}\n"
            . "This link is valid for 1 hour.\n"
            . "If you did not request this, ignore this email.";

        $mail->send();

        return true;

    } catch (Exception $e) {
        error_log('Password reset email error: ' . $e->getMessage());
        return false;
    } catch (\Throwable $e) {
        error_log('Password reset email error: ' . $e->getMessage());
        return false;
    }
}
