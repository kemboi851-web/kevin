<?php
// Process Form - Registration Form Handler
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Database configuration
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'program_center');

// Create database connection
function connectDB() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        // If database doesn't exist, create it
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS);
        if ($conn->connect_error) {
            die(json_encode(['success' => false, 'message' => 'Database connection failed']));
        }
        
        // Create database
        $conn->query("CREATE DATABASE IF NOT EXISTS " . DB_NAME);
        $conn->select_db(DB_NAME);
        
        // Create tables
        createTables($conn);
    }
    
    return $conn;
}

// Create necessary tables
function createTables($conn) {
    // Create users table
    $usersTable = "CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(255) NOT NULL,
        email VARCHAR(255) UNIQUE NOT NULL,
        phone VARCHAR(20),
        birthdate DATE,
        gender ENUM('male', 'female', 'other'),
        interests JSON,
        experience ENUM('beginner', 'intermediate', 'advanced'),
        message TEXT,
        terms_accepted BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    )";
    
    // Create contacts table
    $contactsTable = "CREATE TABLE IF NOT EXISTS contacts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        first_name VARCHAR(255) NOT NULL,
        last_name VARCHAR(255) NOT NULL,
        email VARCHAR(255) NOT NULL,
        phone VARCHAR(20),
        subject ENUM('general', 'project', 'support', 'partnership', 'career'),
        message TEXT NOT NULL,
        newsletter BOOLEAN DEFAULT FALSE,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    
    $conn->query($usersTable);
    $conn->query($contactsTable);
}

// Validate email
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Validate phone number
function validatePhone($phone) {
    return preg_match('/^[0-9]{10}$/', preg_replace('/[^0-9]/', '', $phone));
}

// Sanitize input
function sanitizeInput($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Send email notification
function sendEmailNotification($to, $subject, $message) {
    $headers = "From: noreply@programcenter.com\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: text/html; charset=UTF-8\r\n";
    
    return mail($to, $subject, $message, $headers);
}

// Main processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = connectDB();
    
    try {
        // Check if this is registration form or contact form
        if (isset($_POST['fullName'])) {
            // Registration form processing
            processRegistrationForm($conn);
        } elseif (isset($_POST['firstName'])) {
            // Contact form processing
            processContactForm($conn);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid form data']);
        }
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Processing error: ' . $e->getMessage()]);
    } finally {
        $conn->close();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
}

// Process registration form
function processRegistrationForm($conn) {
    // Get and sanitize form data
    $fullName = sanitizeInput($_POST['fullName'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $birthdate = sanitizeInput($_POST['birthdate'] ?? '');
    $gender = sanitizeInput($_POST['gender'] ?? '');
    $experience = sanitizeInput($_POST['experience'] ?? '');
    $message = sanitizeInput($_POST['message'] ?? '');
    $terms = isset($_POST['terms']) ? 1 : 0;
    
    // Get interests as array
    $interests = isset($_POST['interests']) ? $_POST['interests'] : [];
    $interestsJson = json_encode($interests);
    
    // Validation
    $errors = [];
    
    if (empty($fullName)) {
        $errors[] = 'Full name is required';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!validateEmail($email)) {
        $errors[] = 'Invalid email format';
    }
    
    if (!empty($phone) && !validatePhone($phone)) {
        $errors[] = 'Invalid phone number format';
    }
    
    if (!$terms) {
        $errors[] = 'You must accept the terms and conditions';
    }
    
    if (!empty($errors)) {
        echo json_encode(['success' => false, 'message' => implode(', ', $errors)]);
        return;
    }
    
    // Check if email already exists
    $checkEmail = $conn->prepare("SELECT id FROM users WHERE email = ?");
    $checkEmail->bind_param("s", $email);
    $checkEmail->execute();
    $result = $checkEmail->get_result();
    
    if ($result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Email already registered']);
        return;
    }
    
    // Insert into database
    $stmt = $conn->prepare("INSERT INTO users (full_name, email, phone, birthdate, gender, interests, experience, message, terms_accepted) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssssi", $fullName, $email, $phone, $birthdate, $gender, $interestsJson, $experience, $message, $terms);
    
    if ($stmt->execute()) {
        $userId = $stmt->insert_id;
        
        // Send confirmation email
        $emailSubject = "Welcome to Program Center!";
        $emailMessage = "
        <html>
        <body>
            <h2>Welcome to Program Center, $fullName!</h2>
            <p>Thank you for registering with us. Your account has been successfully created.</p>
            <p><strong>Registration Details:</strong></p>
            <ul>
                <li>Name: $fullName</li>
                <li>Email: $email</li>
                <li>Experience Level: $experience</li>
            </ul>
            <p>We're excited to have you join our community!</p>
            <p>Best regards,<br>Program Center Team</p>
        </body>
        </html>";
        
        sendEmailNotification($email, $emailSubject, $emailMessage);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Registration successful! Check your email for confirmation.',
            'user_id' => $userId
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Process contact form
function processContactForm($conn) {
    // Get and sanitize form data
    $firstName = sanitizeInput($_POST['firstName'] ?? '');
    $lastName = sanitizeInput($_POST['lastName'] ?? '');
    $email = sanitizeInput($_POST['email'] ?? '');
    $phone = sanitizeInput($_POST['phone'] ?? '');
    $subject = sanitizeInput($_POST['subject'] ?? '');
    $message = sanitizeInput($_POST['message'] ?? '');
    $newsletter = isset($_POST['newsletter']) ? 1 : 0;
    
    // Validation
    $errors = [];
    
    if (empty($firstName)) {
        $errors[] = 'First name is required';
    }
    
    if (empty($lastName)) {
        $errors[] = 'Last name is required';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!validateEmail($email)) {
        $errors[] = 'Invalid email format';
    }
    
    if (empty($subject)) {
        $errors[] = 'Subject is required';
    }
    
    if (empty($message)) {
        $errors[] = 'Message is required';
    }
    
    if (!empty($phone) && !validatePhone($phone)) {
        $errors[] = 'Invalid phone number format';
    }
    
    if (!empty($errors)) {
        echo json_encode(['success' => false, 'message' => implode(', ', $errors)]);
        return;
    }
    
    // Insert into database
    $stmt = $conn->prepare("INSERT INTO contacts (first_name, last_name, email, phone, subject, message, newsletter) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->bind_param("ssssssi", $firstName, $lastName, $email, $phone, $subject, $message, $newsletter);
    
    if ($stmt->execute()) {
        $contactId = $stmt->insert_id;
        
        // Send notification email to admin
        $adminEmail = "admin@programcenter.com";
        $adminSubject = "New Contact Form Submission: $subject";
        $adminMessage = "
        <html>
        <body>
            <h2>New Contact Form Submission</h2>
            <p><strong>From:</strong> $firstName $lastName ($email)</p>
            <p><strong>Phone:</strong> $phone</p>
            <p><strong>Subject:</strong> $subject</p>
            <p><strong>Message:</strong></p>
            <p>$message</p>
            <p><strong>Newsletter Subscription:</strong> " . ($newsletter ? 'Yes' : 'No') . "</p>
            <hr>
            <p>This message was sent via the Program Center contact form.</p>
        </body>
        </html>";
        
        sendEmailNotification($adminEmail, $adminSubject, $adminMessage);
        
        // Send confirmation email to user
        $userSubject = "Thank you for contacting Program Center";
        $userMessage = "
        <html>
        <body>
            <h2>Thank you for contacting us, $firstName!</h2>
            <p>We have received your message regarding: <strong>$subject</strong></p>
            <p>Our team will review your message and get back to you within 24-48 hours.</p>
            <p><strong>Your message:</strong></p>
            <p style='background: #f5f5f5; padding: 15px; border-radius: 5px;'>$message</p>
            <p>Best regards,<br>Program Center Team</p>
        </body>
        </html>";
        
        sendEmailNotification($email, $userSubject, $userMessage);
        
        echo json_encode([
            'success' => true, 
            'message' => 'Message sent successfully! We will get back to you soon.',
            'contact_id' => $contactId
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Function to get user data (for admin purposes)
function getUserData($conn, $userId = null) {
    if ($userId) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    } else {
        $result = $conn->query("SELECT * FROM users ORDER BY created_at DESC");
        $users = [];
        while ($row = $result->fetch_assoc()) {
            $users[] = $row;
        }
        return $users;
    }
}

// Function to get contact data (for admin purposes)
function getContactData($conn, $contactId = null) {
    if ($contactId) {
        $stmt = $conn->prepare("SELECT * FROM contacts WHERE id = ?");
        $stmt->bind_param("i", $contactId);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_assoc();
    } else {
        $result = $conn->query("SELECT * FROM contacts ORDER BY created_at DESC");
        $contacts = [];
        while ($row = $result->fetch_assoc()) {
            $contacts[] = $row;
        }
        return $contacts;
    }
}
?>
