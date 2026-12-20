<?php

namespace Vici\Page\Pages;

use Vici\Page\PageRenderer;
use Vici\Session\Session;
use Vici\Model\User\User;
use Vici\Model\Site\Image\ImageRepository;

class ImagePage extends PageRenderer
{

    private Session $session;
    private string $template = 'image.tpl';

    public function __construct(Session $session)
    {
        $this->session = $session;
        parent::__construct($this->template, $session);
        $this->assignTranslatedTemplateVars($this->template);

        $db = $session->getDBConnector();
        $imageRepo = new ImageRepository($db);
        $image = $imageRepo->findById($session->getRequestedItem());

        $user = $session->hasUser() ? $session->getUser() : null;
        $isAdmin = $user !== null && $user->isAdmin();

        // hidden images: admins may still view them; confirmed uploaders
        // may still view (and unhide) their own
        if ($image === null && $user !== null) {
            $hiddenImage = $imageRepo->findById($session->getRequestedItem(), false);
            if ($hiddenImage !== null && ($isAdmin ||
                    ($user->isConfirmed() && $hiddenImage->uploader !== null
                     && $hiddenImage->uploader->getId() === $user->getId()))) {
                $image = $hiddenImage;
            }
        }

        $isUploader = $user !== null && $image !== null && $image->uploader !== null
            && $image->uploader->getId() === $user->getId();
        $canEdit = $isAdmin || $isUploader
            || ($user !== null && $user->getLevel() >= User::LEVEL_CONFIRMED);
        $canHide = $image !== null && ($isAdmin
            || ($isUploader && $user->isConfirmed()));

        if ($canHide && $image !== null && $_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['toggle_hidden'])
            && $session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
            $imageRepo->setHidden($image->id, $image->isPublished);
            header('Location: /image/' . $image->id);
            exit;
        }

        // inline tag editing, same rights as on /vici/{id}: confirmed users
        // may add or remove tag links; labels unknown to the tag set become
        // new tags in the current UI language
        $tagRepo = new \Vici\Model\Site\Tag\TagRepository($db);
        $canAddTags = $user !== null && $user->isConfirmed();
        if ($image !== null && $canAddTags && $_SERVER['REQUEST_METHOD'] === 'POST'
            && (isset($_POST['add_tags']) || isset($_POST['remove_tags']))
            && $session->isCsrfTokenValid($_POST['csrf_token'] ?? null)) {
            $changed = false;
            foreach ((array)($_POST['remove_tags'] ?? []) as $tagId) {
                $tagRepo->unlinkFromImage((int)$tagId, $image->id);
                $changed = true;
            }
            foreach ((array)($_POST['add_tags'] ?? []) as $label) {
                $label = mb_substr(trim((string)$label), 0, 63);
                if (mb_strlen($label) < 2) {
                    continue;
                }
                $tagId = $tagRepo->findTagByLabel($label)
                    ?? $tagRepo->createTag($label, $session->getLanguage());
                if ($tagId !== null) {
                    $tagRepo->linkToImage($tagId, $image->id, $user->getId());
                    $changed = true;
                }
            }
            if ($changed) {
                header('Location: /image/' . $image->id);
                exit;
            }
        }

        if ($image === null) {
            http_response_code(404);
            $this->setTemplate('notfound.tpl');
            $this->assign('title', $this->session->translator->get('Not found.'));
            $this->assign('notfound_message', $this->session->translator->get('Image not found.'));
            return;
        }

        $this->assign('image', $image);
        $this->assign('image_tags', $tagRepo->getForImage($image->id, $session->getLanguageChain()));
        $this->assign('can_add_tags', $canAddTags);
        $this->assign('can_edit', $canEdit);
        $this->assign('can_hide', $canHide);
        $this->assign('is_admin', $isAdmin);

    }

}
