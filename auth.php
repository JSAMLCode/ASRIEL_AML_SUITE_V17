<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function login($user, $pass)
{
    // Hardcoded credentials for simplicity as per requirements
    // User: oficial, Pass: asriel2026
    if ($user === 'oficial' && $pass === 'asriel2026') {
        $_SESSION['user_id'] = 'oficial';
        $_SESSION['username'] = 'Oficial de Cumplimiento';
        return true;
    }
    return false;
}

function logout()
{
    session_destroy();
    header("Location: index.php");
    exit();
}

function checkLogin()
{
    if (!isset($_SESSION['user_id'])) {
        header("Location: login.php");
        exit();
    }
}
?>