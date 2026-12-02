<?php

namespace Tests\Feature;

use Tests\TestCase;

class ClearanceSaleTest extends TestCase
{
    /**
     * Test that the home page displays the clearance sale section under the essence section.
     */
    public function test_home_page_displays_clearance_sale_section_with_specified_percent_off(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);

        // Asserts presence of Clearance Sale section
        $response->assertSee('Clearance Sale');
        $response->assertSee('Limited Stock Clearance');

        // Asserts specified percent off badges are displayed
        $response->assertSee('50% OFF');
        $response->assertSee('45% OFF');
        $response->assertSee('44% OFF');

        // Asserts savings and prices
        $response->assertSee('Save ₹1,000 (50% OFF)');
        $response->assertSee('Save ₹900 (45% OFF)');

        // Asserts removal of "Explore All Clearance Deals" button
        $response->assertDontSee('Explore All Clearance Deals');

        // Asserts section order: "Shop by Category" appears before "Clearance Sale"
        $content = $response->getContent();
        $categoriesPos = strpos($content, 'Shop by Category');
        $clearancePos = strpos($content, 'id="clearance-sale"');

        $this->assertNotFalse($categoriesPos, 'Shop by Category section was not found.');
        $this->assertNotFalse($clearancePos, 'Clearance Sale section was not found.');
        $this->assertTrue($categoriesPos < $clearancePos, 'Clearance Sale must appear below Shop by Category section.');
    }

    /**
     * Test that the website navbar displays Clearance Sale and Our Story instead of Best Sellers and New Arrivals.
     */
    public function test_navbar_displays_clearance_sale_and_our_story_instead_of_best_sellers_and_new_arrivals(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);

        $content = $response->getContent();
        $this->assertMatchesRegularExpression('/<nav\b[^>]*>.*?<\/nav>/s', $content);
        preg_match('/<nav\b[^>]*>.*?<\/nav>/s', $content, $matches);
        $navbarHtml = $matches[0];

        $this->assertStringContainsString('Clearance Sale', $navbarHtml);
        $this->assertStringContainsString('#clearance-sale', $navbarHtml);
        $this->assertStringContainsString('Our Story', $navbarHtml);
        $this->assertStringContainsString('#about', $navbarHtml);
        $this->assertStringNotContainsString('Best Sellers', $navbarHtml);
        $this->assertStringNotContainsString('New Arrivals', $navbarHtml);
    }

    /**
     * Test that clearance sale items contain cart dispatch and WhatsApp links.
     */
    public function test_clearance_sale_items_have_action_buttons_and_cart_dispatch(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);

        // Asserts add-to-cart dispatch trigger
        $response->assertSee('$dispatch(\'add-to-cart\'', false);

        // Asserts WhatsApp order links for quick purchase
        $response->assertSee('https://wa.me/', false);
        $response->assertSee('Buy Now');
    }
}
