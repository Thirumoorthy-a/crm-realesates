<?php
namespace Tests\Feature;
use App\Services\LeadEmailParser;
use Tests\TestCase;
class PortalEmailFormatsTest extends TestCase
{
 public function test_portal_promotions_with_seller_or_support_phone_are_not_leads(): void
 {
  $parser = new LeadEmailParser;
  $this->assertNull($parser->parse('Refresh your property & get more responses', '<p>Dear Seller,</p><p>Still looking to sell? Refresh for free.</p><p>Contact: +91 9876501234</p>', 'info@magicbricks.com'));
  $this->assertNull($parser->parse('Upgrade listing', '<p>Call support: 9876501234</p>', 'no-reply@99acres.com'));
 }
 public function test_magicbricks_sender_name_is_buyer_not_recipient(): void
 {
  $lead=(new LeadEmailParser)->parse('Buyer contacted you','<p>Dear Seller,</p><div>Sender\'s Name: Example Buyer (Individual)</div><div>Mobile: 9876501234</div><div>Email: buyer@example.test</div>','info@magicbricks.com');
  $this->assertSame('Example Buyer',$lead['name']);$this->assertSame('9876501234',$lead['phone']);$this->assertSame('buyer@example.test',$lead['email']);
 }
 public function test_99acres_unlabelled_response_name_and_hyphenated_phone(): void
 {
  $lead=(new LeadEmailParser)->parse('Advertisement Response','<tr><td>Dear Seller</td></tr><tr><td>Details of the response</td></tr><tr><td>Example Buyer [DEALER]</td></tr><tr><td>buyer@example.test</td></tr><tr><td>+91-9876501234 (Verified)</td></tr>','no-reply@99acres.com');
  $this->assertSame('Example Buyer',$lead['name']);$this->assertSame('+919876501234',$lead['phone']);
 }
}
