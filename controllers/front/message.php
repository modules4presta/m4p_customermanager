<?php

/**
 * m4p_customermanager
 *
 * @author    Modules4Presta <contact@modules4presta.io>
 * @copyright 2026 Nice Code sp. z o.o. (Modules4Presta)
 * @license   https://opensource.org/licenses/MIT MIT License
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The customer's conversation with the account manager: the thread and a new message. The customer id is taken from
 * the session, never from the request, so one account cannot write in another's conversation. A sent message
 * redirects back to this page (post/redirect/get); without a manager or with messages off the page leads to the
 * account dashboard.
 */
class M4p_CustomerManagerMessageModuleFrontController extends ModuleFrontController
{
    public $auth = true;

    public $guestAllowed = false;

    /** @var array<string, mixed>|null */
    private $manager;

    /** @var string */
    private $messageError = '';

    /** @var string */
    private $messageValue = '';

    public function init()
    {
        parent::init();

        $this->manager = $this->module->messagesEnabled()
            ? $this->module->getManagerForCustomer((int) $this->context->customer->id)
            : null;
        if (!$this->manager) {
            Tools::redirect($this->context->link->getPageLink('my-account'));
        }
        // Opening the conversation reads the manager's replies; before the menu counts them.
        $this->module->markRead((int) $this->context->customer->id, false);
    }

    public function postProcess()
    {
        if (!Tools::isSubmit('submitM4pCustomerMessage')) {
            return;
        }

        if (!hash_equals(Tools::getToken(false), (string) Tools::getValue('token'))) {
            $this->errors[] = $this->trans('Invalid security token.', [], 'Modules.M4pcustomermanager.Shop');

            return;
        }

        $this->messageValue = trim((string) Tools::getValue('m4p_message'));
        if ($this->messageValue === '') {
            $this->messageError = $this->trans('Write something before sending.', [], 'Modules.M4pcustomermanager.Shop');

            return;
        }
        if (Tools::strlen($this->messageValue) > M4p_CustomerManager::MESSAGE_MAX_LENGTH) {
            $this->messageError = $this->trans(
                'Shorten the message to %max% characters.',
                ['%max%' => M4p_CustomerManager::MESSAGE_MAX_LENGTH],
                'Modules.M4pcustomermanager.Shop'
            );

            return;
        }

        $customer = $this->context->customer;
        $idEmployee = $this->module->getManagerEmployeeId((int) $customer->id);
        if (!$this->module->addMessage((int) $customer->id, $idEmployee, $this->messageValue, true)) {
            $this->errors[] = $this->trans('The message could not be sent. Try again in a moment.', [], 'Modules.M4pcustomermanager.Shop');

            return;
        }
        $this->module->notifyManager($customer, $this->messageValue);

        $this->success[] = $this->trans('Message sent. Your account manager will reply here.', [], 'Modules.M4pcustomermanager.Shop');
        $this->redirectWithNotifications($this->context->link->getModuleLink($this->module->name, 'message', [], true));
    }

    public function initContent()
    {
        parent::initContent();

        $this->context->smarty->assign([
            'm4p_manager' => $this->manager,
            'm4p_messages' => $this->module->getMessages((int) $this->context->customer->id),
            'm4p_message_action' => $this->context->link->getModuleLink($this->module->name, 'message', [], true),
            'm4p_token' => Tools::getToken(false),
            'm4p_message_error' => $this->messageError,
            'm4p_message_value' => $this->messageValue,
            'm4p_message_max' => M4p_CustomerManager::MESSAGE_MAX_LENGTH,
        ]);
        $this->setTemplate('module:m4p_customermanager/views/templates/front/messages.tpl');
    }

    public function getBreadcrumbLinks()
    {
        $breadcrumb = parent::getBreadcrumbLinks();
        $breadcrumb['links'][] = $this->addMyAccountToBreadcrumb();
        $breadcrumb['links'][] = [
            'title' => $this->trans('Messages with your account manager', [], 'Modules.M4pcustomermanager.Shop'),
            'url' => $this->context->link->getModuleLink($this->module->name, 'message', [], true),
        ];

        return $breadcrumb;
    }
}
