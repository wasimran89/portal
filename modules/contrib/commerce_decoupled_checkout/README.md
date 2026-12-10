# Commerce Decoupled Checkout

Commerce Decoupled Checkout provides REST endpoints for creating and processing
Drupal Commerce orders from a decoupled frontend.

## Configuration

The configuration form is available at
`/admin/commerce/config/decoupled-checkout`.

The order create endpoint accepts `type`, `email`, `store`, and `order_items` by
default. The form allows administrators to select additional custom order fields
that clients may submit through the endpoint. Only enable fields that customers
should be allowed to set during checkout.
