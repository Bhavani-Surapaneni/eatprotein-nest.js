<?php

namespace App\Controllers\Nutrition;

use App\Libraries\Nutrition\Family;
use App\Libraries\Nutrition\PhotoUrls;
use CodeIgniter\Controller;

/**
 * GET nutrition/photo/:memberId?exp=&sig= — a family member's photo from a
 * signed link (PhotoUrls). Not a BaseController: image views cannot send the
 * api-access-key header, so the signature is the only key. Every failure is
 * the same 404, so a link reveals nothing about members that exist.
 */
class FamilyPhoto extends Controller
{
    private const TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public function show($memberId)
    {
        $id = (int) $memberId;
        $expires = $this->request->getGet('exp');
        $photo = $id > 0 ? Family::storedPhoto($id) : null;
        $type = $photo ? (self::TYPES[strtolower(pathinfo($photo['file'], PATHINFO_EXTENSION))] ?? null) : null;

        if (!$photo || !$type || !PhotoUrls::isValid($id, $photo['path'], $expires, $this->request->getGet('sig'))) {
            return $this->response->setStatusCode(404)->setContentType('application/json')
                ->setBody(json_encode(['status' => false, 'statusCode' => 404, 'responseCode' => 404, 'result' => null,
                    'message' => 'Photo not found or link expired', 'errorCode' => 'NOT_FOUND', 'errors' => null]));
        }

        $maxAge = max(0, (int) $expires - time());
        // Replace CodeIgniter's default no-store header (setHeader would add to it).
        $this->response->removeHeader('Cache-control');
        return $this->response
            ->setStatusCode(200)
            ->setContentType($type)
            // Private: the app may cache it until the link expires; a shared cache never may.
            ->setHeader('Cache-control', "private, max-age=$maxAge")
            ->setHeader('X-Content-Type-Options', 'nosniff')
            ->setBody(file_get_contents($photo['file']));
    }
}
