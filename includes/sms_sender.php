<?php
class SMSSender {
    // Text SMS API credentials
    private $apiKey = '59c5825a8c0d1491e6d47cc0889c1ee0'; // Replace with your actual API key
    private $partnerID = '13994'; // Replace with your actual partner ID
    private $sender = 'TextSMS'; // Sender ID (must be approved by Text SMS)
    private $apiUrl = 'https://sms.textsms.co.ke/api/services/sendsms/';

    /**
     * Format phone number to 2547XXXXXXXX format
     */
    private function formatPhoneNumber($number) {
        // Remove all non-numeric characters
        $number = preg_replace('/[^0-9]/', '', $number);
        
        // If number starts with 0, replace with 254
        if (strlen($number) == 10 && $number[0] === '0') {
            $number = '254' . substr($number, 1);
        }
        // If number starts with +254, remove the +
        elseif (strlen($number) == 12 && strpos($number, '254') === 0) {
            // Already in correct format
        }
        // If number is 9 digits, add 254
        elseif (strlen($number) == 9) {
            $number = '254' . $number;
        }
        
        return $number;
    }
    
    /**
     * Send SMS using Text SMS API
     * @param string|array $recipients Single phone number or array of numbers
     * @param string $message The message to send
     * @return array Response data with status and details
     */
    public function sendSMS($recipients, $message) {
        // Validate message
        if (empty($message)) {
            error_log("Error: Message cannot be empty");
            return ['success' => false, 'error' => 'Message cannot be empty'];
        }
        
        // Format recipients if array
        $mobile = is_array($recipients) ? $recipients[0] : $recipients;
        
        // Log the SMS sending attempt with more details
        error_log("\n" . str_repeat("=", 50));
        error_log("=== SMS Sending Attempt at " . date('Y-m-d H:i:s') . " ===");
        error_log("Original Phone Number: " . $mobile);
        
        // Validate phone number
        if (empty($mobile)) {
            error_log("Error: Phone number is empty");
            return ['success' => false, 'error' => 'Phone number is empty'];
        }
        
        // Format the phone number
        $formattedMobile = $this->formatPhoneNumber($mobile);
        error_log("Formatted Phone Number: " . $formattedMobile);
        
        // Validate formatted phone number
        if (strlen($formattedMobile) !== 12 || !preg_match('/^254[0-9]{9}$/', $formattedMobile)) {
            error_log("Error: Invalid phone number format after formatting");
            return ['success' => false, 'error' => 'Invalid phone number format'];
        }
        
        error_log("Sender: " . $this->sender);
        error_log("Message Length: " . strlen($message));
        
        try {
            // Prepare payload for Text SMS API
            $payload = [
                "partnerID" => $this->partnerID,
                "apikey" => $this->apiKey,
                "mobile" => $formattedMobile,
                "message" => $message,
                "shortcode" => $this->sender
            ];
            
            $jsonPayload = json_encode($payload);
            if ($jsonPayload === false) {
                $jsonError = json_last_error_msg();
                error_log("JSON Encode Error: " . $jsonError);
                return ['success' => false, 'error' => 'Failed to encode request data: ' . $jsonError];
            }
            error_log("Request Payload: " . $jsonPayload);

            // Initialize cURL
            $ch = curl_init($this->apiUrl);
            
            // Set cURL options
            $curlOptions = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Accept: application/json'
                ],
                CURLOPT_POSTFIELDS => $jsonPayload,
                CURLOPT_SSL_VERIFYPEER => false, // For testing only, use true in production with proper certificates
                CURLOPT_VERBOSE => true
            ];
            
            curl_setopt_array($ch, $curlOptions);
            
            // Debug: Log the actual request being sent
            $verbose = fopen('php://temp', 'w+');
            curl_setopt($ch, CURLOPT_STDERR, $verbose);
            
            error_log("cURL Options: " . print_r($curlOptions, true));

            $response = curl_exec($ch);
            $error = curl_error($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            
            // Get verbose output for debugging
            rewind($verbose);
            $verboseLog = stream_get_contents($verbose);
            fclose($verbose);
            
            error_log("=== cURL Verbose Log ===\n" . $verboseLog);
            error_log("=== API Response ===");
            error_log("HTTP Code: " . $httpCode);
            error_log("cURL Error: " . ($error ?: 'None'));
            error_log("Response: " . $response);
            
            // Log request headers for debugging
            $requestHeaders = [];
            if (function_exists('curl_getinfo')) {
                $requestHeaders = curl_getinfo($ch, CURLINFO_HEADER_OUT);
            }
            error_log("Request Headers: " . print_r($requestHeaders, true));
            
            curl_close($ch);

            if ($error) {
                throw new Exception("cURL Error: " . $error);
            }
            
            if ($httpCode !== 200) {
                $errorMsg = "API returned HTTP code: " . $httpCode;
                if ($httpCode === 401) {
                    $errorMsg .= " - Invalid API Key or Partner ID";
                } elseif ($httpCode === 403) {
                    $errorMsg .= " - Forbidden. Check your account status or permissions";
                } elseif ($httpCode === 400) {
                    $errorMsg .= " - Bad Request. Check your request parameters";
                } elseif ($httpCode === 500) {
                    $errorMsg .= " - Server Error. Please try again later";
                }
                throw new Exception($errorMsg);
            }

            // Decode the response
            $responseData = json_decode($response, true);
            
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception("Invalid JSON response: " . $response);
            }

            // Check if the message was sent successfully
            if (isset($responseData['responses'][0]['response-code']) && $responseData['responses'][0]['response-code'] == 200) {
                $messageId = $responseData['responses'][0]['messageid'] ?? 'N/A';
                error_log("SMS sent successfully to: " . $mobile . ". Message ID: " . $messageId);
                
                // Format response to match expected format
                return [
                    'status' => 'success',
                    'message' => 'Message sent successfully',
                    'message_id' => $messageId,
                    'status_desc' => 'Sent',
                    'raw_response' => $responseData
                ];
            } else {
                $errorMsg = $responseData['responses'][0]['response-description'] ?? 'Unknown error from API';
                throw new Exception("SMS sending failed: " . $errorMsg);
            }

        } catch (Exception $e) {
            $errorMsg = "SMS Sending Error: " . $e->getMessage();
            error_log($errorMsg);
            error_log("Stack trace: " . $e->getTraceAsString());
            return [
                'success' => false,
                'error' => $errorMsg,
                'code' => $e->getCode()
            ];
        }
    }
}
?>
