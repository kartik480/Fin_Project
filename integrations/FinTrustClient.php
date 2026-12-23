<?php
/**
 * Copy this one file into your core banking system (PHP 7.4+ with curl).
 * It does not touch your database. Keep the API key in your server config.
 *
 *   $ft = new FinTrustClient('https://your-fintrust-server', $apiKey);
 *   $r  = $ft->submit('/path/statement.pdf', 'LOAN-10422', 'consent', 'Form 7 signed 12 Dec 2026', 'loan-10422-stmt-1');
 *   // Save $r['reference'] with the loan, then later:
 *   $r  = $ft->result($reference);   // $r['status']: completed, accepted, rejected; or not decided yet: pending_review, info_requested, escalated
 */
class FinTrustClient
{
    private $base;
    private $key;

    public function __construct($baseUrl, $apiKey) { $this->base = rtrim($baseUrl, '/'); $this->key = $apiKey; }

    /** Use the same $requestId when you retry, so no second case is created. */
    public function submit($file, $customerRef, $legalBasis, $consentNote, $requestId, $pdfPassword = '')
    {
        return $this->call('/api/v1/india/bank-statements', array(
            'statement' => new CURLFile($file, 'application/octet-stream', basename($file)), 'customer_ref' => $customerRef,
            'legal_basis' => $legalBasis, 'consent_note' => $consentNote, 'pdf_password' => $pdfPassword,
        ), array('Idempotency-Key: ' . $requestId));
    }

    public function result($reference) { return $this->call('/api/v1/india/bank-statements/' . rawurlencode($reference)); }

    private function call($path, $post = null, $headers = array())
    {
        $c = curl_init($this->base . $path);
        curl_setopt_array($c, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_TIMEOUT => 90,
            CURLOPT_HTTPHEADER => array_merge(array('Authorization: Bearer ' . $this->key), $headers)));
        if ($post !== null) curl_setopt($c, CURLOPT_POSTFIELDS, $post);
        $body = curl_exec($c);
        $code = curl_getinfo($c, CURLINFO_HTTP_CODE);
        if ($body === false) throw new RuntimeException('FinTrust could not be reached: ' . curl_error($c));
        $data = json_decode($body, true);
        if ($code >= 300 || !is_array($data)) throw new RuntimeException(isset($data['message']) ? $data['message'] : "FinTrust returned HTTP $code");
        return $data;
    }
}
