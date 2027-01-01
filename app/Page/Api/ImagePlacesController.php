<?php

namespace Vici\Page\Api;

use Vici\Model\Site\Image\ImageLibraryRepository;
use Vici\Security\AccessControl;
use Vici\Session\Session;

class ImagePlacesController
{
    public function __construct(private Session $session) {}

    public function handle(): void
    {
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json; charset=utf-8');
        if (!$this->session->hasUser() || !$this->session->getUser()->isTrusted()) {
            AccessControl::denyAccess();
        }
        $repo = new ImageLibraryRepository($this->session->getDBConnector());
        try {
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $csrf = $_POST['csrf_token'] ?? null;
                if (!is_string($csrf) || !$this->session->isCsrfTokenValid($csrf)) {
                    AccessControl::denyAccess();
                }
                $site = filter_var($_POST['site'] ?? null, FILTER_VALIDATE_INT);
                $selected = $_POST['selected'] ?? [];
                if (!$site || $site < 1 || !is_array($selected) || !$selected || count($selected)>ImageLibraryRepository::PAGE_SIZE) {
                    throw new \InvalidArgumentException();
                }
                foreach ($selected as $id=>$links) {
                    if (!is_int($id) || $id < 1 || !is_string($links)) throw new \InvalidArgumentException();
                }
                $user = $this->session->getUser()->getId();
                $result = match ($_POST['action'] ?? 'link') {
                    'link' => ['added'=>$repo->link($site, $selected, $user)],
                    'unlink' => ['removed'=>$repo->unlink($site, array_keys($selected), $user)],
                    default => throw new \InvalidArgumentException(),
                };
            } elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
                http_response_code(405);
                return;
            } elseif (is_string($_GET['term'] ?? null)) {
                $result = $repo->searchPlaces(mb_substr(trim($_GET['term']),0,100));
            } else {
                $bounds = is_string($_GET['bounds'] ?? null) ? explode(',', $_GET['bounds']) : [];
                if (count($bounds)!==4 || count(array_filter($bounds,'is_numeric'))!==4) {
                    throw new \InvalidArgumentException();
                }
                [$west,$south,$east,$north] = array_map('floatval',$bounds);
                if ($west < -180 || $east > 180 || $south < -90 || $north > 90
                    || $west >= $east || $south >= $north || $east-$west>12 || $north-$south>12) {
                    throw new \InvalidArgumentException();
                }
                $result = $repo->inView($west,$south,$east,$north);
            }
            echo json_encode($result, JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\InvalidArgumentException $e) {
            http_response_code(400);
            echo '{"error":"invalid"}';
        } catch (\DomainException $e) {
            http_response_code(409);
            echo '{"error":"changed"}';
        }
    }

    /**
     * POST /api/image-description — the photo library changes only the
     * description. original is the text the editor started from.
     */
    public function describe(): void
    {
        header('Cache-Control: private, no-store');
        header('Content-Type: application/json; charset=utf-8');
        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->session->hasUser() || !$this->session->getUser()->isTrusted()
            || !is_string($csrf) || !$this->session->isCsrfTokenValid($csrf)) {
            AccessControl::denyAccess();
        }
        $id = filter_var($_POST['image'] ?? null, FILTER_VALIDATE_INT);
        $text = $_POST['description'] ?? null;
        $original = $_POST['original'] ?? null;
        if (!$id || !is_string($text) || !is_string($original) || !mb_check_encoding($text, 'UTF-8')
            || mb_strlen($text) > ImageLibraryRepository::MAX_DESCRIPTION) {
            http_response_code(400);
            echo '{"error":"invalid"}';
            return;
        }
        try {
            $repo = new ImageLibraryRepository($this->session->getDBConnector());
            echo json_encode(['description'=>$repo->describe($id, $text, $original)], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\DomainException $e) {
            http_response_code(409);
            echo '{"error":"changed"}';
        }
    }
}
