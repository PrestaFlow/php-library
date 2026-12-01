<?php

namespace PrestaFlow\Tests\Unit\Pages;

use PHPUnit\Framework\TestCase;
use PrestaFlow\Library\Pages\BackOfficePage;

final class BackOfficeLegacyListLinksTest extends TestCase
{
    public function testConfirmLinkUrlIsReadFromTheOnclick(): void
    {
        $onclick = "confirm_link('', 'Delete selected item?\\n\\nName: Quality', 'Yes', 'No', "
            . "'index.php?controller=AdminCustomerThreads&amp;id_customer_thread=1&amp;deletecustomer_thread&amp;token=ab.c-d_e', '#')";

        $this->assertSame(
            'index.php?controller=AdminCustomerThreads&id_customer_thread=1&deletecustomer_thread&token=ab.c-d_e',
            BackOfficePage::confirmLinkUrl($onclick)
        );
        $this->assertNull(BackOfficePage::confirmLinkUrl('return false;'));
        $this->assertNull(BackOfficePage::confirmLinkUrl(''));
    }

    public function testAdminUrlsAreMadeAbsolute(): void
    {
        $this->assertSame(
            'https://shop.test/admin-dev/index.php?controller=AdminModules',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev', 'index.php?controller=AdminModules')
        );
        $this->assertSame(
            'https://shop.test/admin-dev/index.php?a=1',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev/', '/admin-dev/index.php?a=1')
        );
        $this->assertSame(
            'https://other.test/x',
            BackOfficePage::resolveAdminUrl('https://shop.test/admin-dev/', 'https://other.test/x')
        );
    }
}
