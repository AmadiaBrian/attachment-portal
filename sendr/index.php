<?php
// ============================
// TextSMS Kenya API Integration (Send SMS + Check Balance)
// ============================

// API URLs
$apiUrlSend = "https://sms.textsms.co.ke/api/services/sendsms/";
$apiUrlBalance = "https://sms.textsms.co.ke/api/services/getbalance/"; // usually this is the pattern

// Your account credentials
$partnerID = "13994";          // <-- Replace with your actual partner ID
$apiKey    = "59c5825a8c0d1491e6d47cc0889c1ee0";    // <-- Replace with your actual API key

// Initialize result variables
$result = null;
$balanceResult = null;

// ------------------- SEND SMS -------------------
if (isset($_POST['send'])) {
    $mobile  = trim($_POST['mobile']);
    $message = trim($_POST['message']);

    // Build the request data
    $data = [
        "partnerID" => $partnerID,
        "apikey" => $apiKey,
        "mobile" => $mobile,
        "message" => $message,
        "shortcode" => "TextSMS"
    ];

    // Convert to JSON
    $jsonData = json_encode($data);

    // cURL setup
    $ch = curl_init($apiUrlSend);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);

    // Execute and decode response
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        $result = [
            'status' => 'error',
            'message' => 'Failed to connect to the server: ' . $error
        ];
    } else {
        $result = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $result = [
                'status' => 'error',
                'message' => 'Invalid response from server',
                'raw_response' => $response
            ];
        } else if (isset($result['responses'][0]['response-code']) && $result['responses'][0]['response-code'] == 200) {
            $result = [
                'status' => 'success',
                'message' => '✅ Message sent successfully!',
                'details' => [
                    'Recipient' => $result['responses'][0]['mobile'],
                    'Message ID' => $result['responses'][0]['messageid'],
                    'Network ID' => $result['responses'][0]['networkid'],
                    'Status' => $result['responses'][0]['response-description']
                ]
            ];
        } else {
            $result = [
                'status' => 'error',
                'message' => 'Failed to send message',
                'details' => $result['responses'][0]['response-description'] ?? 'Unknown error occurred',
                'code' => $result['responses'][0]['response-code'] ?? $httpCode
            ];
        }
    }
}

// ------------------- CHECK BALANCE -------------------
if (isset($_POST['check_balance'])) {
    $data = [
        "apikey" => $apiKey,
        "partnerID" => $partnerID
    ];

    $jsonData = json_encode($data);

    $ch = curl_init($apiUrlBalance);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($response === false) {
        $balanceResult = [
            'status' => 'error',
            'message' => 'Failed to connect to the server: ' . $error
        ];
    } else {
        $balanceData = json_decode($response, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $balanceResult = [
                'status' => 'error',
                'message' => 'Invalid response from server',
                'raw_response' => $response
            ];
        } else if ($httpCode == 200 && isset($balanceData['credit'])) {
            $balanceResult = [
                'status' => 'success',
                'message' => 'Your current SMS credit balance is: KES ' . number_format($balanceData['credit'], 2),
                'credit' => $balanceData['credit'],
                'partner_id' => $balanceData['partner-id'] ?? 'N/A'
            ];
        } else {
            $balanceResult = [
                'status' => 'error',
                'message' => $balanceData['response-description'] ?? 'Failed to check balance',
                'code' => $balanceData['response-code'] ?? $httpCode
            ];
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TextSMS Kenya API Integration</title>
<style>
    body {
        font-family: Arial, sans-serif;
        background: #f5f6fa;
        padding: 40px;
    }
    .container {
        background: white;
        padding: 25px;
        border-radius: 10px;
        max-width: 460px;
        margin: auto;
        box-shadow: 0 0 10px rgba(0,0,0,0.1);
    }
    input, textarea {
        width: 100%;
        padding: 10px;
        margin-top: 8px;
        margin-bottom: 15px;
        border-radius: 5px;
        border: 1px solid #ccc;
    }
    button {
        background-color: #007bff;
        color: white;
        border: none;
        padding: 10px 15px;
        border-radius: 5px;
        cursor: pointer;
    }
    button:hover { background-color: #0056b3; }
    .section { margin-bottom: 25px; }
    .result {
        margin-top: 15px;
        padding: 10px;
        border-radius: 5px;
    }
    .alert {
        padding: 15px;
        margin: 10px 0;
        border-radius: 5px;
    }
    .alert.success {
        background-color: #d4edda;
        color: #155724;
        border: 1px solid #c3e6cb;
    }
    .alert.error {
        background-color: #f8d7da;
        color: #721c24;
        border: 1px solid #f5c6cb;
    }
    .details {
        margin-top: 10px;
        padding: 10px;
        background: rgba(255, 255, 255, 0.5);
        border-radius: 4px;
    }
    pre {
        background: #f0f0f0;
        padding: 10px;
        border-radius: 5px;
        font-size: 13px;
        white-space: pre-wrap;
    }
</style>
</head>
<body>
<div class="container">
    <h2>📱 TextSMS Kenya API Integration</h2>

    <!-- SEND SMS FORM -->
    <div class="section">
        <h3>Send SMS</h3>
        <form method="POST">
            <label>Mobile Number:</label>
            <input type="text" name="mobile" placeholder="e.g. 0712345678" required>

            <label>Message:</label>
            <textarea name="message" rows="4" placeholder="Enter message..." required></textarea>

            <button type="submit" name="send">Send SMS</button>
        </form>

        <?php if (isset($result)): ?>
            <div class="result">
                <?php if ($result['status'] === 'success'): ?>
                    <div class="alert success">
                        <h4><?php echo htmlspecialchars($result['message']); ?></h4>
                        <div class="details">
                            <?php foreach ($result['details'] as $label => $value): ?>
                                <p><strong><?php echo htmlspecialchars($label); ?>:</strong> <?php echo htmlspecialchars($value); ?></p>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="alert error">
                        <h4>❌ Error</h4>
                        <p><?php echo htmlspecialchars($result['message']); ?></p>
                        <?php if (isset($result['details'])): ?>
                            <p><small>Details: <?php echo htmlspecialchars($result['details']); ?></small></p>
                        <?php endif; ?>
                        <?php if (isset($result['code'])): ?>
                            <p><small>Error Code: <?php echo htmlspecialchars($result['code']); ?></small></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- CHECK BALANCE FORM -->
    <div class="balance-container">
        <h3>Check Account Balance</h3>
        <form method="POST">
            <button type="submit" name="check_balance">Check Balance</button>
        </form>
        <?php if (isset($balanceResult)): ?>
            <div class="result">
                <?php if ($balanceResult['status'] === 'success'): ?>
                    <div class="alert success">
                        <h4>✅ Balance Information</h4>
                        <p><strong>Status:</strong> <?php echo htmlspecialchars($balanceResult['message']); ?></p>
                        <p><strong>Partner ID:</strong> <?php echo htmlspecialchars($balanceResult['partner_id']); ?></p>
                    </div>
                <?php else: ?>
                    <div class="alert error">
                        <h4>❌ Error</h4>
                        <p><?php echo htmlspecialchars($balanceResult['message']); ?></p>
                        <?php if (isset($balanceResult['code'])): ?>
                            <p><small>Error Code: <?php echo htmlspecialchars($balanceResult['code']); ?></small></p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
