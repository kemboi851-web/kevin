<?php
// Contact Form Processor - Separate handler for contact form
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
            status ENUM('new', 'in_progress', 'completed', 'closed') DEFAULT 'new',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )";
        
        $conn->query($contactsTable);
    }
    
    return $conn;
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

// Generate auto-reply message based on subject
function generateAutoReply($subject, $firstName, $message) {
    $replies = [
        'general' => [
            'subject' => 'Thank you for your inquiry - Program Center',
            'message' => "
            <html>
            <body>
                <h2>Thank you for contacting Program Center, $firstName!</h2>
                <p>We have received your general inquiry and our team will review it carefully.</p>
                <p>We typically respond to general inquiries within 24 hours.</p>
                <div style='background: #f0f8ff; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <h3>What happens next?</h3>
                    <ul>
                        <li>Our team will review your message</li>
                        <li>We'll route your inquiry to the appropriate department</li>
                        <li>You'll receive a personalized response within 24 hours</li>
                    </ul>
                </div>
                <p>Best regards,<br>Program Center Team</p>
            </body>
            </html>"
        ],
        'project' => [
            'subject' => 'Project Discussion Request Received - Program Center',
            'message' => "
            <html>
            <body>
                <h2>Project Discussion Request Received!</h2>
                <p>Thank you for your interest in discussing a project with Program Center, $firstName!</p>
                <div style='background: #f0fff0; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <h3>Next Steps for Your Project:</h3>
                    <ol>
                        <li>Our project coordinator will review your requirements</li>
                        <li>We'll schedule a consultation call within 48 hours</li>
                        <li>You'll receive a detailed project proposal</li>
                        <li>We'll discuss timeline, budget, and deliverables</li>
                    </ol>
                </div>
                <p><strong>Your Project Message:</strong></p>
                <div style='background: #f5f5f5; padding: 15px; border-radius: 5px; font-style: italic;'>$message</div>
                <p>We're excited to potentially work with you!</p>
                <p>Best regards,<br>Program Center Project Team</p>
            </body>
            </html>"
        ],
        'support' => [
            'subject' => 'Support Request Received - Program Center',
            'message' => "
            <html>
            <body>
                <h2>Support Request Received - Program Center</h2>
                <p>Thank you for contacting our support team, $firstName!</p>
                <div style='background: #fff0f5; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <h3>Support Process:</h3>
                    <ul>
                        <li>Your ticket has been created and assigned to our support team</li>
                        <li>Priority response time: 2-4 hours during business hours</li>
                        <li>You'll receive updates on your support request</li>
                        <li>For urgent issues, please call our support hotline</li>
                    </ul>
                </div>
                <p><strong>Support Ticket Details:</strong></p>
                <div style='background: #f5f5f5; padding: 15px; border-radius: 5px;'>$message</div>
                <p>We're committed to resolving your issue quickly!</p>
                <p>Best regards,<br>Program Center Support Team</p>
            </body>
            </html>"
        ],
        'partnership' => [
            'subject' => 'Partnership Inquiry - Program Center',
            'message' => "
            <html>
            <body>
                <h2>Partnership Inquiry Received - Program Center</h2>
                <p>Thank you for your interest in partnering with Program Center, $firstName!</p>
                <div style='background: #f5f5dc; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <h3>Partnership Opportunities:</h3>
                    <ul>
                        <li>Technology partnerships</li>
                        <li>Service collaborations</li>
                        <li>Reseller programs</li>
                        <li>Strategic alliances</li>
                    </ul>
                </div>
                <p>Our business development team will review your proposal and contact you within 48 hours.</p>
                <p><strong>Your Partnership Message:</strong></p>
                <div style='background: #f5f5f5; padding: 15px; border-radius: 5px;'>$message</div>
                <p>We look forward to exploring potential collaboration!</p>
                <p>Best regards,<br>Program Center Business Development Team</p>
            </body>
            </html>"
        ],
        'career' => [
            'subject' => 'Career Inquiry - Program Center',
            'message' => "
            <html>
            <body>
                <h2>Career Inquiry Received - Program Center</h2>
                <p>Thank you for your interest in career opportunities at Program Center, $firstName!</p>
                <div style='background: #f0f8ff; padding: 15px; border-radius: 5px; margin: 20px 0;'>
                    <h3>Current Opportunities:</h3>
                    <ul>
                        <li>Full Stack Developer</li>
                        <li>UI/UX Designer</li>
                        <li>Project Manager</li>
                        <li>Marketing Specialist</li>
                        <li>Business Analyst</li>
                    </ul>
                </div>
                <p>Our HR team will review your inquiry and contact you about relevant positions.</p>
                <p><strong>Your Career Message:</strong></p>
                <div style='background: #f5f5f5; padding: 15px; border-radius: 5px;'>$message</div>
                <p>We're always looking for talented individuals to join our team!</p>
                <p>Best regards,<br>Program Center HR Team</p>
            </body>
            </html>"
        ]
    ];
    
    return $replies[$subject] ?? $replies['general'];
}

// Main processing
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $conn = connectDB();
    
    try {
        processContactForm($conn);
    } catch (Exception $e) {
        echo json_encode(['success' => false, 'message' => 'Processing error: ' . $e->getMessage()]);
    } finally {
        $conn->close();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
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
    } elseif (!preg_match('/^[a-zA-Z\s]{2,50}$/', $firstName)) {
        $errors[] = 'First name should only contain letters and be 2-50 characters';
    }
    
    if (empty($lastName)) {
        $errors[] = 'Last name is required';
    } elseif (!preg_match('/^[a-zA-Z\s]{2,50}$/', $lastName)) {
        $errors[] = 'Last name should only contain letters and be 2-50 characters';
    }
    
    if (empty($email)) {
        $errors[] = 'Email is required';
    } elseif (!validateEmail($email)) {
        $errors[] = 'Invalid email format';
    }
    
    if (empty($subject)) {
        $errors[] = 'Subject is required';
    } elseif (!in_array($subject, ['general', 'project', 'support', 'partnership', 'career'])) {
        $errors[] = 'Invalid subject selection';
    }
    
    if (empty($message)) {
        $errors[] = 'Message is required';
    } elseif (strlen($message) < 10) {
        $errors[] = 'Message should be at least 10 characters long';
    } elseif (strlen($message) > 1000) {
        $errors[] = 'Message should not exceed 1000 characters';
    }
    
    if (!empty($phone) && !validatePhone($phone)) {
        $errors[] = 'Invalid phone number format (10 digits required)';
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
        
        // Generate personalized auto-reply
        $autoReply = generateAutoReply($subject, $firstName, $message);
        
        // Send notification email to admin
        $adminEmail = "admin@programcenter.com";
        $adminSubject = "New Contact Form Submission: " . ucfirst($subject);
        $adminMessage = "
        <html>
        <body>
            <h2>New Contact Form Submission</h2>
            <div style='background: #f5f5f5; padding: 15px; border-radius: 5px; margin: 15px 0;'>
                <p><strong>Contact ID:</strong> #$contactId</p>
                <p><strong>From:</strong> $firstName $lastName ($email)</p>
                <p><strong>Phone:</strong> " . (!empty($phone) ? $phone : 'Not provided') . "</p>
                <p><strong>Subject:</strong> " . ucfirst($subject) . "</p>
                <p><strong>Newsletter:</strong> " . ($newsletter ? 'Subscribed' : 'Not subscribed') . "</p>
                <p><strong>Submitted:</strong> " . date('Y-m-d H:i:s') . "</p>
            </div>
            
            <h3>Message:</h3>
            <div style='background: #e8f4f8; padding: 15px; border-radius: 5px; border-left: 4px solid #007bff;'>
                $message
            </div>
            
            <div style='margin-top: 20px; padding: 10px; background: #fff3cd; border-radius: 5px;'>
                <p><strong>Action Required:</strong> Please respond to this inquiry within 24 hours.</p>
            </div>
            
            <hr>
            <p style='color: #666; font-size: 12px;'>This message was sent via the Program Center contact form.</p>
        </body>
        </html>";
        
        sendEmailNotification($adminEmail, $adminSubject, $adminMessage);
        
        // Send personalized confirmation email to user
        sendEmailNotification($email, $autoReply['subject'], $autoReply['message']);
        
        // Add to newsletter if requested
        if ($newsletter) {
            addToNewsletter($conn, $email, $firstName, $lastName);
        }
        
        echo json_encode([
            'success' => true, 
            'message' => 'Message sent successfully! We will get back to you soon.',
            'contact_id' => $contactId,
            'auto_reply_sent' => true
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $stmt->error]);
    }
    
    $stmt->close();
}

// Add to newsletter
function addToNewsletter($conn, $email, $firstName, $lastName) {
    // Create newsletter table if it doesn't exist
    $newsletterTable = "CREATE TABLE IF NOT EXISTS newsletter_subscribers (
        id INT AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(255) UNIQUE NOT NULL,
        first_name VARCHAR(255),
        last_name VARCHAR(255),
        subscribed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        status ENUM('active', 'unsubscribed') DEFAULT 'active'
    )";
    
    $conn->query($newsletterTable);
    
    // Insert subscriber
    $stmt = $conn->prepare("INSERT IGNORE INTO newsletter_subscribers (email, first_name, last_name) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $email, $firstName, $lastName);
    $stmt->execute();
    $stmt->close();
}

// Function to get contact statistics
function getContactStats($conn) {
    $stats = [];
    
    // Total contacts
    $result = $conn->query("SELECT COUNT(*) as total FROM contacts");
    $stats['total_contacts'] = $result->fetch_assoc()['total'];
    
    // Contacts by subject
    $result = $conn->query("SELECT subject, COUNT(*) as count FROM contacts GROUP BY subject");
    $stats['by_subject'] = [];
    while ($row = $result->fetch_assoc()) {
        $stats['by_subject'][$row['subject']] = $row['count'];
    }
    
    // Recent contacts (last 7 days)
    $result = $conn->query("SELECT COUNT(*) as recent FROM contacts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)");
    $stats['recent_contacts'] = $result->fetch_assoc()['recent'];
    
    // Newsletter subscribers
    $result = $conn->query("SELECT COUNT(*) as subscribers FROM newsletter_subscribers WHERE status = 'active'");
    $stats['newsletter_subscribers'] = $result->fetch_assoc()['subscribers'];
    
    return $stats;
}

// Function to export contacts to CSV
function exportContacts($conn) {
    $result = $conn->query("SELECT * FROM contacts ORDER BY created_at DESC");
    
    $filename = "contacts_export_" . date('Y-m-d') . ".csv";
    
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    
    $output = fopen('php://output', 'w');
    
    // Header row
    fputcsv($output, ['ID', 'First Name', 'Last Name', 'Email', 'Phone', 'Subject', 'Message', 'Newsletter', 'Status', 'Created At']);
    
    // Data rows
    while ($row = $result->fetch_assoc()) {
        fputcsv($output, [
            $row['id'],
            $row['first_name'],
            $row['last_name'],
            $row['email'],
            $row['phone'],
            $row['subject'],
            $row['message'],
            $row['newsletter'] ? 'Yes' : 'No',
            $row['status'],
            $row['created_at']
        ]);
    }
    
    fclose($output);
    exit();
}
?>
