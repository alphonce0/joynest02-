<?php
// Simple manual AfricasTalking SDK for SMS without Composer or namespaces

class AfricasTalking
{
    private $username;
    private $apiKey;
    private $baseUrl = "https://api.africastalking.com/version1/messaging";

    public function __construct($username, $apiKey)
    {
        $this->username = $username;
        $this->apiKey = $apiKey;
    }

    public function sms()
    {
        // Return an SMS sender instance tied to this AfricasTalking client
        return new SMS($this->username, $this->apiKey, $this->baseUrl);
    }
}

class SMS
{
    private $username;
    private $apiKey;
    private $baseUrl;

    public function __construct($username, $apiKey, $baseUrl)
    {
        $this->username = $username;
        $this->apiKey = $apiKey;
        $this->baseUrl = $baseUrl;
    }

    public function send($params)
    {
        $postData = http_build_query([
            'username' => $this->username,
            'to' => $params['to'],
            'message' => $params['message'],
        ]);

        $ch = curl_init($this->baseUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postData);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "apiKey: {$this->apiKey}",
            "Accept: application/json",
            "Content-Type: application/x-www-form-urlencoded"
        ]);

        $response = curl_exec($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            throw new Exception("Curl error: " . $error);
        }

        $decoded = json_decode($response, true);

        if (
            isset($decoded['SMSMessageData']['Recipients'][0]['status']) &&
            $decoded['SMSMessageData']['Recipients'][0]['status'] === 'Success'
        ) {
            return $decoded;
        } else {
            $msg = $decoded['SMSMessageData']['Message'] ?? 'Unknown error';
            throw new Exception("SMS sending failed: " . $msg);
        }
    }
}

