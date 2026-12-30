# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project
adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [3.0.1] - 2026-12-30

### Security

- Messages and the note for the customer are printed as plain text with line breaks.

## [3.0.0] - 2026-12-04

### Added

- A contact e-mail and a photo per account manager in the module configuration, next to the phone. Without a contact
  e-mail the customer sees the employee's login e-mail. Photos are stored in every format of `PS_IMAGE_FORMAT`.
- A default account manager for customers who have none chosen in their customer form.
- Switches for the manager in the top bar and for the message thread.
- The conversation with the account manager has its own page in the customer account (`message` controller, template
  `views/templates/front/messages.tpl`, overridable in the theme): the manager's details, the thread and a new
  message. A sent message reloads the page with a confirmation; an empty or too long message shows the error at the
  field. Customers without a manager, or with messages off, go to the account dashboard.
- `$m4p_manager_chat_url` on every page for a signed-in customer with a manager, for the theme's account menu and
  manager card.
- E-mails about new messages (setting "E-mail about new messages", on by default): the manager when the customer
  writes, with the customer's address as Reply-To; the customer when the manager replies, with the link to the
  conversation.
- Read state of the messages (`read_at`). `$m4p_manager_chat_unread` gives the customer the number of the manager's
  unread replies for the account menu; opening the conversation reads them. The customer page in the back office shows
  the number of the customer's new messages and reads them; the customer list has a "New messages" column.

### Changed

- The account block shows the manager's photo and name in `.m4p-manager-box__person`; icons come from the theme's SVG
  sprite (`_partials/icon.tpl`) and the account block shows none on a theme without it.
- Colours follow the theme's CSS custom properties, with neutral defaults.
- Message dates use the date format of the shop language.
- The account block is rendered once per page, even when the theme calls `displayCustomerAccount` twice.
- Messages are limited to 2000 characters, on the shop page and in the back office.
- The conversation on the customer page in the back office shows the customer's messages on the left and the
  manager's on the right.

### Upgrade

- `upgrade/upgrade-2.1.0.php` adds the `email` and `photo` columns and the display settings,
  `upgrade/upgrade-2.2.0.php` adds the e-mail setting (on) and `upgrade/upgrade-2.3.0.php` adds `read_at`, set to the
  message date for existing messages. Each skips what exists; assignments, notes, phones and messages are kept.

## [2.0.0] - 2026-09-28

### Added

- A note written by the account manager and shown to the customer on their account.
- A message thread between the account manager and the customer: the employee writes from the
  customer page in the back office, the customer replies from their account.
- English and Polish translations, MIT license and the standard documentation set.

### Security

- Messages are posted through an admin controller behind the employee session on one side, and a
  front controller that requires a signed-in customer and a valid token on the other. The customer
  id always comes from the session, never from the request, so nobody can write in or read someone
  else's conversation.

## [1.0.0] - 2026-09-01

### Added

- An employee assigned as account manager, edited in the customer form, shown on the customer
  account with e-mail and phone, and listed as a sortable column in the customer grid.
