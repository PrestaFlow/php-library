<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;

final class ReviewsAndContactPagesTest extends TestCase
{
    private function make(string $page, string $locale = 'en'): object
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\' . $page . '\\Page';
        $globals = [
            'PS_VERSION' => '9.0.0',
            'LOCALE' => $locale,
            'PREFIX_LOCALE' => false,
            'BO' => ['URL' => 'http://localhost/admin/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'FO' => ['URL' => 'http://localhost/', 'EMAIL' => 'a@b.c', 'PASSWD' => 'x'],
            'DEBUG' => false,
            'VERBOSE' => false,
        ];

        return new $class(locale: $locale, patchVersion: '9.0.0', globals: $globals, customs: []);
    }

    public function testProductPageDeclaresTheReviewBlock(): void
    {
        $page = $this->make('FrontOffice\\Product');
        foreach (['hasReviewForm', 'requireReviewForm', 'postReview', 'getPostedReviewMessage', 'isReviewAwaitingModeration', 'getPostReviewError', 'hasReview'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#post-product-comment-form [name="comment_title"]', $page->selectors['reviewTitleInput']);
        $this->assertSame('#post-product-comment-form [name="comment_content"]', $page->selectors['reviewContentInput']);
        $this->assertSame('.product-comment-list-item:not(#empty-product-comment)', $page->selectors['reviewListItems']);
    }

    public function testModeratedReviewConfirmationIsTranslated(): void
    {
        $this->assertSame(
            'Your comment has been submitted and will be available once approved by a moderator.',
            $this->make('FrontOffice\\Product')->message('reviewAwaitingModeration')
        );
        $this->assertSame(
            'Votre commentaire a bien été enregistré. Il sera publié dès qu\'un modérateur l\'aura approuvé.',
            $this->make('FrontOffice\\Product', 'fr')->message('reviewAwaitingModeration')
        );
    }

    public function testTextIsNormalized(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Product\\Page';
        $this->assertSame('a b', $class::normalizeText(" a \n\t b "));
    }

    public function testContactSubjectIsFoundByItsLabel(): void
    {
        $class = 'PrestaFlow\\Library\\Pages\\v9\\FrontOffice\\Contact\\Page';
        $subjects = ['2' => 'Service client', '7' => 'PrestaFlow demo'];

        $this->assertSame('7', $class::subjectId($subjects, ' prestaflow demo '));
        $this->assertNull($class::subjectId($subjects, 'Webmaster'));
        $this->assertTrue(method_exists($this->make('FrontOffice\\Contact'), 'getSubjects'));
    }

    public function testContactsPageDeclaresItsGrid(): void
    {
        $page = $this->make('BackOffice\\Contacts');
        foreach (['goTo', 'hasContact', 'addContact', 'deleteContact'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('#contact_grid_table', $page->selectors['grid']);
        $this->assertSame('input[name^="contact[title]"]', $page->selectors['formTitleInputs']);
        $this->assertSame('#contact_is_messages_saving_enabled_1', $page->selectors['formMessagesSavingOn']);

        $class = 'PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Contacts\\Page';
        $this->assertTrue($class::sameTitle(' PrestaFlow demo', 'prestaflow DEMO'));
        $this->assertFalse($class::sameTitle('PrestaFlow demo', 'PrestaFlow demo 2'));
    }

    public function testCustomerServiceCanOpenReadAndDeleteAThread(): void
    {
        $page = $this->make('BackOffice\\CustomerService');
        foreach (['hasThreadFrom', 'threadContactOf', 'openThreadFrom', 'threadContains', 'deleteThreadFrom'] as $method) {
            $this->assertTrue(method_exists($page, $method), $method);
        }
        $this->assertSame('.message-item-text', $page->selectors['messageText']);
    }

    public function testReviewModalAndPrefixDeletionsAreDeclared(): void
    {
        $this->assertSame('#post-product-comment-modal', $this->make('FrontOffice\\Product')->selectors['reviewModal']);

        $reviews = new \ReflectionMethod('PrestaFlow\\Library\\Pages\\v9\\BackOffice\\Modules\\ProductComments\\Page', 'deleteReviewsTitled');
        $this->assertSame('prefix', $reviews->getParameters()[0]->getName());

        $threads = new \ReflectionMethod('PrestaFlow\\Library\\Pages\\v9\\BackOffice\\CustomerService\\Page', 'deleteThreadFrom');
        $this->assertSame('prefix', $threads->getParameters()[1]->getName());
        $this->assertFalse($threads->getParameters()[1]->getDefaultValue());
    }
}
