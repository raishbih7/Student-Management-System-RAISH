<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';

// Check if user is logged in and is admin
if (!isLoggedIn() || getUserRole() !== 'admin') {
    setFlashMessage('danger', 'You do not have permission to access this page.');
    redirect(SITE_URL . '/login.php');
}

// Get database instance
$db = Database::getInstance();

// Check if payment ID is provided
if (!isset($_GET['id']) || empty($_GET['id'])) {
    setFlashMessage('danger', 'Payment ID is required.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$paymentId = (int)$_GET['id'];

// Get payment details first to get teacher_id for redirect
$stmt = $db->prepare("SELECT teacher_id FROM salary_payments WHERE id = ?");
$stmt->bind_param("i", $paymentId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    setFlashMessage('danger', 'Payment not found.');
    redirect(SITE_URL . '/admin/manage-teachers.php');
}

$payment = $result->fetch_assoc();
$teacherId = $payment['teacher_id'];

// Delete the payment
$stmt = $db->prepare("DELETE FROM salary_payments WHERE id = ?");
$stmt->bind_param("i", $paymentId);

if ($stmt->execute()) {
    // Log the activity
    logActivity("Deleted salary payment ID: $paymentId");
    
    setFlashMessage('success', 'Payment deleted successfully.');
} else {
    setFlashMessage('danger', 'Failed to delete payment.');
}

// Redirect back to teacher salary page
redirect(SITE_URL . "/admin/teacher-salary.php?teacher_id=$teacherId"); 