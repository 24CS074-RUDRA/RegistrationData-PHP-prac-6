<?php
// registration.php
// Enhanced registration system with better security and structure

class RegistrationHandler {
    private $conn;
    private $errors = [];
    private $success = false;
    private $insertedId = null;
    
    public function __construct() {
        $this->initializeDatabase();
    }
    
    private function initializeDatabase() {
        $config = [
            'servername' => "localhost",
            'username' => "root",
            'password' => "",
            'database' => "student_registration"
        ];
        
        // Create connection
        $this->conn = new mysqli($config['servername'], $config['username'], $config['password']);
        
        if ($this->conn->connect_error) {
            $this->errors[] = "Database connection failed: " . $this->conn->connect_error;
            return;
        }
        
        // Create database if not exists
        $this->conn->query("CREATE DATABASE IF NOT EXISTS `{$config['database']}` 
                           CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $this->conn->select_db($config['database']);
        
        // Create table
        $createTableSql = "
        CREATE TABLE IF NOT EXISTS `registrations` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            `full_name` VARCHAR(255) NOT NULL,
            `student_id` VARCHAR(50) NOT NULL UNIQUE,
            `mobile_number` VARCHAR(20) NOT NULL,
            `email` VARCHAR(150) NOT NULL UNIQUE,
            `gender` ENUM('male', 'female', 'other') NOT NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `student_id_idx` (`student_id`),
            INDEX `email_idx` (`email`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ";
        
        if (!$this->conn->query($createTableSql)) {
            $this->errors[] = "Table creation failed: " . $this->conn->error;
        }
    }
    
    private function validateInput($data) {
        $errors = [];
        
        // Required fields validation
        $required = ['fullName', 'studentId', 'mobileNumber', 'email', 'gender'];
        foreach ($required as $field) {
            if (empty(trim($data[$field] ?? ''))) {
                $errors[] = ucfirst($field) . " is required";
            }
        }
        
        // Email validation
        if (!empty($data['email']) && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format";
        }
        
        // Mobile validation (basic)
        if (!empty($data['mobileNumber']) && !preg_match('/^[0-9+\-\s()]{10,}$/', $data['mobileNumber'])) {
            $errors[] = "Invalid mobile number format";
        }
        
        // Student ID validation (alphanumeric)
        if (!empty($data['studentId']) && !preg_match('/^[a-zA-Z0-9\-_]+$/', $data['studentId'])) {
            $errors[] = "Student ID can only contain letters, numbers, hyphens, and underscores";
        }
        
        return $errors;
    }
    
    private function sanitizeInput($data) {
        $sanitized = [];
        foreach ($data as $key => $value) {
            $sanitized[$key] = trim(htmlspecialchars($value, ENT_QUOTES, 'UTF-8'));
        }
        return $sanitized;
    }
    
    public function processRegistration($postData) {
        // Validate request method
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->errors[] = "Invalid request method";
            return false;
        }
        
        // Validate input
        $validationErrors = $this->validateInput($postData);
        if (!empty($validationErrors)) {
            $this->errors = array_merge($this->errors, $validationErrors);
            return false;
        }
        
        // Sanitize input
        $data = $this->sanitizeInput($postData);
        
        try {
            // Check for duplicates
            $checkStmt = $this->conn->prepare(
                "SELECT id FROM registrations WHERE student_id = ? OR email = ?"
            );
            $checkStmt->bind_param("ss", $data['studentId'], $data['email']);
            $checkStmt->execute();
            $result = $checkStmt->get_result();
            
            if ($result->num_rows > 0) {
                $this->errors[] = "Student ID or Email already exists";
                $checkStmt->close();
                return false;
            }
            $checkStmt->close();
            
            // Insert new registration
            $insertStmt = $this->conn->prepare(
                "INSERT INTO registrations (full_name, student_id, mobile_number, email, gender) 
                 VALUES (?, ?, ?, ?, ?)"
            );
            $insertStmt->bind_param(
                "sssss", 
                $data['fullName'], 
                $data['studentId'], 
                $data['mobileNumber'], 
                $data['email'], 
                $data['gender']
            );
            
            if ($insertStmt->execute()) {
                $this->insertedId = $insertStmt->insert_id;
                $this->success = true;
            } else {
                $this->errors[] = "Registration failed: " . $insertStmt->error;
            }
            
            $insertStmt->close();
            
        } catch (Exception $e) {
            $this->errors[] = "Database error: " . $e->getMessage();
        }
        
        return $this->success;
    }
    
    public function getNewRecord() {
        if (!$this->insertedId) return null;
        
        $stmt = $this->conn->prepare(
            "SELECT id, full_name, student_id, mobile_number, email, gender, created_at 
             FROM registrations WHERE id = ?"
        );
        $stmt->bind_param("i", $this->insertedId);
        $stmt->execute();
        $result = $stmt->get_result();
        $record = $result->fetch_assoc();
        $stmt->close();
        
        return $record;
    }
    
    public function getAllRecords() {
        $records = [];
        $result = $this->conn->query(
            "SELECT id, full_name, student_id, mobile_number, email, gender, created_at 
             FROM registrations ORDER BY created_at DESC"
        );
        
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $records[] = $row;
            }
            $result->free();
        }
        
        return $records;
    }
    
    public function getErrors() {
        return $this->errors;
    }
    
    public function isSuccess() {
        return $this->success;
    }
    
    public function close() {
        if ($this->conn) {
            $this->conn->close();
        }
    }
}

// Process the registration
$registration = new RegistrationHandler();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $registration->processRegistration($_POST);
}

$newRecord = $registration->getNewRecord();
$allRecords = $registration->getAllRecords();
$errors = $registration->getErrors();
$success = $registration->isSuccess();

$registration->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Registration Result</title>
    <style>
        :root {
            --primary: #4361ee;
            --success: #4cc9f0;
            --danger: #f72585;
            --warning: #ff9e00;
            --dark: #2b2d42;
            --light: #f8f9fa;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
}
        
        
        .container {
            background: white;
            border-radius: 15px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
            padding: 30px;
            max-width: 1000px;
            width: 100%;
        }
        
        .header {
            text-align: center;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--light);
        }
        
        .header h1 {
            color: var(--dark);
            margin-bottom: 10px;
            font-size: 2.2rem;
        }
        
        .header p {
            color: #6c757d;
            font-size: 1.1rem;
        }
        
        .alert {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            border-left: 4px solid;
        }
        
        .alert-success {
            background: #e8f5e8;
            border-color: var(--success);
            color: #155724;
        }
        
        .alert-error {
            background: #fde8e8;
            border-color: var(--danger);
            color: #721c24;
        }
        
        .record-card {
            background: var(--light);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 25px;
            border-left: 4px solid var(--success);
        }
        
        .record-title {
            color: var(--dark);
            margin-bottom: 15px;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
        }
        
        .info-item {
            display: flex;
            flex-direction: column;
        }
        
        .info-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 5px;
            font-size: 0.9rem;
        }
        
        .info-value {
            color: #495057;
            font-size: 1rem;
        }
        
        .actions {
            display: flex;
            gap: 15px;
            margin-top: 25px;
            flex-wrap: wrap;
        }
        
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: #3a56d4;
            transform: translateY(-2px);
        }
        
        .btn-outline {
            background: transparent;
            color: var(--primary);
            border: 2px solid var(--primary);
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: white;
        }
        
        .records-section {
            margin-top: 40px;
        }
        
        .section-title {
            color: var(--dark);
            margin-bottom: 20px;
            font-size: 1.5rem;
        }
        
        .table-container {
            overflow-x: auto;
            border-radius: 10px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.05);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }
        
        th, td {
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #e9ecef;
        }
        
        th {
            background: var(--primary);
            color: white;
            font-weight: 600;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .empty-state {
            text-align: center;
            padding: 40px;
            color: #6c757d;
        }
        
        .empty-state i {
            font-size: 3rem;
            margin-bottom: 15px;
            color: #dee2e6;
        }
        
        @media (max-width: 768px) {
            .container {
                padding: 20px;
                margin: 10px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            .actions {
                flex-direction: column;
            }
            
            .btn {
                justify-content: center;
            }
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="fas fa-user-graduate"></i> Registration Result</h1>
            <p>Your registration has been processed</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <h3><i class="fas fa-exclamation-triangle"></i> Registration Issues</h3>
                <ul style="margin-top: 10px; margin-left: 20px;">
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <?php if ($success && $newRecord): ?>
            <div class="alert alert-success">
                <h3><i class="fas fa-check-circle"></i> Registration Successful!</h3>
                <p style="margin-top: 10px;">Your registration has been completed successfully.</p>
            </div>

            <div class="record-card">
                <h3 class="record-title"><i class="fas fa-id-card"></i> New Registration Details</h3>
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Full Name</span>
                        <span class="info-value"><?php echo htmlspecialchars($newRecord['full_name']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Student ID</span>
                        <span class="info-value"><?php echo htmlspecialchars($newRecord['student_id']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Mobile Number</span>
                        <span class="info-value"><?php echo htmlspecialchars($newRecord['mobile_number']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Email</span>
                        <span class="info-value"><?php echo htmlspecialchars($newRecord['email']); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Gender</span>
                        <span class="info-value"><?php echo htmlspecialchars(ucfirst($newRecord['gender'])); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Registration Date</span>
                        <span class="info-value"><?php echo htmlspecialchars($newRecord['created_at']); ?></span>
                    </div>
                </div>
            </div>
        <?php elseif (!$success && empty($errors)): ?>
            <div class="alert alert-error">
                <h3><i class="fas fa-times-circle"></i> Registration Failed</h3>
                <p style="margin-top: 10px;">Please check your information and try again.</p>
            </div>
        <?php endif; ?>

        <div class="actions">
            <a href="index.html" class="btn btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Registration Form
            </a>
            <a href="view_registrations.php" class="btn btn-outline">
                <i class="fas fa-list"></i> View All Registrations
            </a>
        </div>

        <div class="records-section">
            <h2 class="section-title"><i class="fas fa-users"></i> All Registrations</h2>
            
            <?php if (empty($allRecords)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No Registrations Found</h3>
                    <p>No students have registered yet.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Full Name</th>
                                <th>Student ID</th>
                                <th>Mobile</th>
                                <th>Email</th>
                                <th>Gender</th>
                                <th>Registered</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($allRecords as $record): ?>
                            <tr>
                                <td><?php echo (int)$record['id']; ?></td>
                                <td><?php echo htmlspecialchars($record['full_name']); ?></td>
                                <td><?php echo htmlspecialchars($record['student_id']); ?></td>
                                <td><?php echo htmlspecialchars($record['mobile_number']); ?></td>
                                <td><?php echo htmlspecialchars($record['email']); ?></td>
                                <td><?php echo htmlspecialchars(ucfirst($record['gender'])); ?></td>
                                <td><?php echo date('M j, Y g:i A', strtotime($record['created_at'])); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>