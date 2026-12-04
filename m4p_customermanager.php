<?php

declare(strict_types=1);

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

use PrestaShop\PrestaShop\Core\Grid\Column\Type\DataColumn;
use PrestaShop\PrestaShop\Core\Grid\Filter\Filter;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;

require_once __DIR__ . '/classes/M4pCustomerManagerMedia.php';

class M4p_CustomerManager extends Module
{
    public const FORM_FIELD = 'm4p_manager_id';
    public const FORM_NOTE = 'm4p_manager_note';
    public const CONFIG_DEFAULT_EMPLOYEE = 'M4P_CUSTOMERMANAGER_DEFAULT_EMPLOYEE';
    public const CONFIG_SHOW_NAV = 'M4P_CUSTOMERMANAGER_SHOW_NAV';
    public const CONFIG_SHOW_MESSAGES = 'M4P_CUSTOMERMANAGER_SHOW_MESSAGES';
    public const CONFIG_NOTIFY = 'M4P_CUSTOMERMANAGER_NOTIFY';
    public const MESSAGE_MAX_LENGTH = 2000;

    private bool $accountBlockRendered = false;

    public function __construct()
    {
        $this->name = 'm4p_customermanager';
        $this->tab = 'administration';
        $this->version = '3.0.0';
        $this->author = 'Modules4Presta';
        $this->need_instance = 0;
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = $this->trans('Account manager', [], 'Modules.M4pcustomermanager.Admin');
        $this->description = $this->trans('Assigns an employee to a customer, shows their contact details on the account and lets the two write to each other.', [], 'Modules.M4pcustomermanager.Admin');
    }

    public function install(): bool
    {
        return parent::install()
            && $this->installDb()
            && $this->installConfiguration()
            && $this->registerHook('actionCustomerFormBuilderModifier')
            && $this->registerHook('actionAfterCreateCustomerFormHandler')
            && $this->registerHook('actionAfterUpdateCustomerFormHandler')
            && $this->registerHook('displayCustomerAccount')
            && $this->registerHook('displayNav2')
            && $this->registerHook('actionFrontControllerSetMedia')
            && $this->registerHook('actionCustomerGridDefinitionModifier')
            && $this->registerHook('actionCustomerGridQueryBuilderModifier')
            && $this->registerHook('displayAdminCustomers')
            && $this->installTab();
    }

    public function uninstall(): bool
    {
        $this->uninstallTab();
        M4pCustomerManagerMedia::deleteAll();
        foreach ([self::CONFIG_DEFAULT_EMPLOYEE, self::CONFIG_SHOW_NAV, self::CONFIG_SHOW_MESSAGES, self::CONFIG_NOTIFY] as $key) {
            Configuration::deleteByName($key);
        }

        return $this->uninstallDb() && parent::uninstall();
    }

    public function installConfiguration(): bool
    {
        return Configuration::updateValue(self::CONFIG_DEFAULT_EMPLOYEE, 0)
            && Configuration::updateValue(self::CONFIG_SHOW_NAV, 1)
            && Configuration::updateValue(self::CONFIG_SHOW_MESSAGES, 1)
            && Configuration::updateValue(self::CONFIG_NOTIFY, 1);
    }

    protected function installTab(): bool
    {
        $tab = new Tab();
        $tab->class_name = 'AdminM4pCustomerMessage';
        $tab->module = $this->name;
        $tab->id_parent = -1;
        $tab->active = true;
        $tab->name = [];

        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'Account manager messages';
        }

        return (bool) $tab->add();
    }

    protected function uninstallTab(): bool
    {
        $idTab = (int) Tab::getIdFromClassName('AdminM4pCustomerMessage');
        if (!$idTab) {
            return true;
        }

        return (bool) (new Tab($idTab))->delete();
    }

    protected function installDb(): bool
    {
        $queries = [
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'm4p_customer_manager` (
                `id_customer` INT UNSIGNED NOT NULL,
                `id_employee` INT UNSIGNED NOT NULL,
                `note` TEXT NULL DEFAULT NULL,
                `date_add` DATETIME NOT NULL,
                `date_upd` DATETIME NOT NULL,
                PRIMARY KEY (`id_customer`),
                KEY `id_employee` (`id_employee`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;',
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'm4p_employee_phone` (
                `id_employee` INT UNSIGNED NOT NULL,
                `phone` VARCHAR(64) NOT NULL DEFAULT \'\',
                `email` VARCHAR(255) NOT NULL DEFAULT \'\',
                `photo` VARCHAR(64) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id_employee`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;',
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'm4p_customer_message` (
                `id_message` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `id_customer` INT UNSIGNED NOT NULL,
                `id_employee` INT UNSIGNED NOT NULL DEFAULT 0,
                `from_customer` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                `message` TEXT NOT NULL,
                `date_add` DATETIME NOT NULL,
                `read_at` DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (`id_message`),
                KEY `conversation` (`id_customer`, `date_add`)
            ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4;',
        ];

        foreach ($queries as $sql) {
            if (!Db::getInstance()->execute($sql)) {
                return false;
            }
        }

        return true;
    }

    protected function uninstallDb(): bool
    {
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'm4p_customer_manager`');
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'm4p_employee_phone`');
        Db::getInstance()->execute('DROP TABLE IF EXISTS `' . _DB_PREFIX_ . 'm4p_customer_message`');

        return true;
    }

    /* ---------------------------------------------------------------------
     * Admin: "Account manager" field in the customer edit form (Symfony)
     * ------------------------------------------------------------------- */

    public function hookActionCustomerFormBuilderModifier(array $params): void
    {
        /** @var \Symfony\Component\Form\FormBuilderInterface $formBuilder */
        $formBuilder = $params['form_builder'];
        $idCustomer = (int) ($params['id'] ?? 0);

        $choices = ['– ' . $this->trans('no account manager', [], 'Modules.M4pcustomermanager.Admin') . ' –' => 0];
        foreach ($this->getActiveEmployees() as $emp) {
            $label = trim($emp['firstname'] . ' ' . $emp['lastname']) . ' (' . $emp['email'] . ')';
            $choices[$label] = (int) $emp['id_employee'];
        }

        $formBuilder->add(self::FORM_FIELD, ChoiceType::class, [
            'label' => $this->trans('Account manager', [], 'Modules.M4pcustomermanager.Admin'),
            'required' => false,
            'choices' => $choices,
            'placeholder' => false,
            'attr' => ['class' => 'm4p-manager-select'],
            'help' => $this->trans('The employee looking after this customer. Their phone, e-mail and photo are set in the module configuration. Without a choice the customer sees the default manager.', [], 'Modules.M4pcustomermanager.Admin'),
        ]);

        $formBuilder->add(self::FORM_NOTE, TextareaType::class, [
            'label' => $this->trans('Note for the customer', [], 'Modules.M4pcustomermanager.Admin'),
            'required' => false,
            'attr' => ['rows' => 3],
            'help' => $this->trans('Shown to the customer on their account, under the account manager.', [], 'Modules.M4pcustomermanager.Admin'),
        ]);

        $params['data'][self::FORM_FIELD] = $idCustomer ? $this->getEmployeeIdForCustomer($idCustomer) : 0;
        $params['data'][self::FORM_NOTE] = $idCustomer ? $this->getNoteForCustomer($idCustomer) : '';
        $formBuilder->setData($params['data']);
    }

    public function hookActionAfterCreateCustomerFormHandler(array $params): void
    {
        $this->persistManager($params);
    }

    public function hookActionAfterUpdateCustomerFormHandler(array $params): void
    {
        $this->persistManager($params);
    }

    private function persistManager(array $params): void
    {
        $idCustomer = (int) ($params['id'] ?? 0);
        if (!$idCustomer) {
            return;
        }

        $formData = $params['form_data'] ?? [];
        $idEmployee = isset($formData[self::FORM_FIELD]) ? (int) $formData[self::FORM_FIELD] : 0;
        $note = trim((string) ($formData[self::FORM_NOTE] ?? ''));

        if ($idEmployee <= 0 && $note === '') {
            Db::getInstance()->delete('m4p_customer_manager', 'id_customer = ' . $idCustomer);

            return;
        }

        Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'm4p_customer_manager` (`id_customer`, `id_employee`, `note`, `date_add`, `date_upd`)
            VALUES (' . $idCustomer . ', ' . $idEmployee . ', "' . pSQL($note) . '", NOW(), NOW())
            ON DUPLICATE KEY UPDATE `id_employee` = ' . $idEmployee . ', `note` = "' . pSQL($note) . '", `date_upd` = NOW()'
        );
    }

    /* ---------------------------------------------------------------------
     * Customer list (grid): "Account manager" column + name filter
     * ------------------------------------------------------------------- */

    public function hookActionCustomerGridDefinitionModifier(array $params): void
    {
        if (empty($params['definition'])) {
            return;
        }

        /** @var \PrestaShop\PrestaShop\Core\Grid\Definition\GridDefinition $definition */
        $definition = $params['definition'];

        $definition->getColumns()->addAfter(
            'email',
            (new DataColumn('m4p_manager'))
                ->setName($this->trans('Account manager', [], 'Modules.M4pcustomermanager.Admin'))
                ->setOptions(['field' => 'm4p_manager_name', 'sortable' => true])
        );

        $definition->getColumns()->addAfter(
            'm4p_manager',
            (new DataColumn('m4p_unread'))
                ->setName($this->trans('New messages', [], 'Modules.M4pcustomermanager.Admin'))
                ->setOptions(['field' => 'm4p_unread', 'sortable' => false])
        );

        $definition->getFilters()->add(
            (new Filter('m4p_manager', TextType::class))
                ->setAssociatedColumn('m4p_manager')
                ->setTypeOptions([
                    'required' => false,
                    'attr' => ['placeholder' => $this->trans('Search by manager', [], 'Modules.M4pcustomermanager.Admin')],
                ])
        );
    }

    public function hookActionCustomerGridQueryBuilderModifier(array $params): void
    {
        if (empty($params['search_query_builder']) || empty($params['search_criteria'])) {
            return;
        }

        /** @var \Doctrine\DBAL\Query\QueryBuilder $searchQb */
        $searchQb = $params['search_query_builder'];
        $criteria = $params['search_criteria'];
        $prefix = _DB_PREFIX_;
        $nameExpr = "CONCAT(me.firstname, ' ', me.lastname)";

        // Manager name column (1:1 relation, no row duplication).
        $searchQb->addSelect($nameExpr . ' AS m4p_manager_name');
        // Unread messages of the customer, empty when there are none.
        $searchQb->addSelect('(SELECT NULLIF(COUNT(*), 0) FROM ' . $prefix . 'm4p_customer_message mcmsg
            WHERE mcmsg.id_customer = c.id_customer AND mcmsg.from_customer = 1 AND mcmsg.read_at IS NULL) AS m4p_unread');
        $this->joinManager($searchQb, $prefix);

        // Filter by manager name (on both search + count, so pagination stays correct).
        $filters = $criteria->getFilters();
        if (!empty($filters['m4p_manager'])) {
            $searchQb->andWhere($nameExpr . ' LIKE :m4p_manager');
            $searchQb->setParameter('m4p_manager', '%' . $filters['m4p_manager'] . '%');

            if (!empty($params['count_query_builder'])) {
                /** @var \Doctrine\DBAL\Query\QueryBuilder $countQb */
                $countQb = $params['count_query_builder'];
                $this->joinManager($countQb, $prefix);
                $countQb->andWhere($nameExpr . ' LIKE :m4p_manager');
                $countQb->setParameter('m4p_manager', '%' . $filters['m4p_manager'] . '%');
            }
        }

        // Sort by the manager column.
        if (in_array($criteria->getOrderBy(), ['m4p_manager', 'm4p_manager_name'], true)) {
            $searchQb->orderBy('m4p_manager_name', $criteria->getOrderWay() ?: 'ASC');
        }
    }

    /**
     * @param \Doctrine\DBAL\Query\QueryBuilder $qb
     */
    private function joinManager($qb, string $prefix): void
    {
        $qb->leftJoin('c', $prefix . 'm4p_customer_manager', 'mcm', 'mcm.id_customer = c.id_customer');
        $qb->leftJoin('mcm', $prefix . 'employee', 'me', 'me.id_employee = mcm.id_employee');
    }

    /* ---------------------------------------------------------------------
     * Front: account manager info block on the customer account page
     * ------------------------------------------------------------------- */

    public function hookActionFrontControllerSetMedia(): void
    {
        $path = 'modules/' . $this->name . '/views/css/front.css';
        $this->context->controller->registerStylesheet(
            'm4p-customermanager',
            $path,
            ['version' => (string) @filemtime(_PS_ROOT_DIR_ . '/' . $path)]
        );
        $chatUrl = $this->chatUrl();
        $this->context->smarty->assign([
            'm4p_manager_chat_url' => $chatUrl,
            'm4p_manager_chat_unread' => $chatUrl !== '' ? $this->countUnread((int) $this->context->customer->id, false) : 0,
        ]);
    }

    /**
     * The customer's conversation page, '' when messages are off or the customer has no manager (the theme shows the
     * menu row and the manager card's button only with it).
     */
    public function chatUrl(): string
    {
        $customer = $this->context->customer;
        if (!$this->messagesEnabled() || !$customer || !$customer->isLogged() || $customer->is_guest
            || !$this->getManagerForCustomer((int) $customer->id)) {
            return '';
        }

        return $this->context->link->getModuleLink($this->name, 'message', [], true);
    }

    /**
     * The theme may call displayCustomerAccount more than once per page (account menu and the
     * account page list); the block with its form is rendered only the first time.
     */
    public function hookDisplayCustomerAccount(array $params): string
    {
        $idCustomer = (int) ($this->context->customer->id ?? 0);
        if (!$idCustomer || $this->accountBlockRendered) {
            return '';
        }

        $manager = $this->getManagerForCustomer($idCustomer);
        if (!$manager) {
            return '';
        }
        $this->accountBlockRendered = true;

        $showMessages = $this->messagesEnabled();
        $this->context->smarty->assign([
            'm4p_manager' => $manager,
            'm4p_note' => $this->getNoteForCustomer($idCustomer),
            'm4p_show_messages' => $showMessages,
            'm4p_messages' => $showMessages ? $this->getMessages($idCustomer) : [],
            'm4p_message_action' => $this->context->link->getModuleLink($this->name, 'message', [], true),
            'm4p_token' => Tools::getToken(false),
            'm4p_icon_tpl' => $this->iconTemplate(),
        ]);

        return $this->display(__FILE__, 'views/templates/hook/account_manager.tpl');
    }

    /**
     * Compact account-manager bar in the top menu (logged-in customers only).
     */
    public function hookDisplayNav2(array $params): string
    {
        $idCustomer = (int) ($this->context->customer->id ?? 0);
        if (!$idCustomer || !Configuration::get(self::CONFIG_SHOW_NAV)) {
            return '';
        }

        $manager = $this->getManagerForCustomer($idCustomer);
        if (!$manager) {
            return '';
        }

        $this->context->smarty->assign(['m4p_manager' => $manager, 'm4p_icon_tpl' => $this->iconTemplate()]);

        return $this->display(__FILE__, 'views/templates/hook/account_manager_nav.tpl');
    }

    public function getNoteForCustomer(int $idCustomer): string
    {
        return (string) Db::getInstance()->getValue(
            'SELECT `note` FROM `' . _DB_PREFIX_ . 'm4p_customer_manager` WHERE `id_customer` = ' . $idCustomer
        );
    }

    /* ---------------------------------------------------------------------
     * Messages between the account manager and the customer
     * ------------------------------------------------------------------- */

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getMessages(int $idCustomer): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT m.*, e.`firstname`, e.`lastname`
            FROM `' . _DB_PREFIX_ . 'm4p_customer_message` m
            LEFT JOIN `' . _DB_PREFIX_ . 'employee` e ON e.`id_employee` = m.`id_employee`
            WHERE m.`id_customer` = ' . $idCustomer . '
            ORDER BY m.`date_add` ASC, m.`id_message` ASC'
        );

        $messages = [];
        foreach ($rows ?: [] as $row) {
            $messages[] = [
                'id_message' => (int) $row['id_message'],
                'from_customer' => (bool) $row['from_customer'],
                'author' => $row['from_customer']
                    ? ''
                    : trim((string) $row['firstname'] . ' ' . (string) $row['lastname']),
                'message' => $row['message'],
                'date_add' => Tools::displayDate((string) $row['date_add']) . ', ' . date('H:i', (int) strtotime((string) $row['date_add'])),
            ];
        }

        return $messages;
    }

    public function addMessage(int $idCustomer, int $idEmployee, string $message, bool $fromCustomer): bool
    {
        $message = trim($message);
        if ($idCustomer <= 0 || $message === '') {
            return false;
        }

        return (bool) Db::getInstance()->execute(
            'INSERT INTO `' . _DB_PREFIX_ . 'm4p_customer_message`
            (`id_customer`, `id_employee`, `from_customer`, `message`, `date_add`)
            VALUES (' . $idCustomer . ', ' . $idEmployee . ', ' . (int) $fromCustomer . ', "'
            . pSQL(Tools::substr($message, 0, self::MESSAGE_MAX_LENGTH)) . '", NOW())'
        );
    }

    /**
     * E-mails the manager about a customer's message; the reply goes to the customer's address.
     */
    public function notifyManager(Customer $customer, string $message): void
    {
        $manager = Configuration::get(self::CONFIG_NOTIFY) ? $this->getManagerForCustomer((int) $customer->id) : null;
        if (!$manager || !Validate::isEmail((string) $manager['email'])) {
            return;
        }
        $this->sendMessageMail('m4p_manager_message', (int) $customer->id_lang, (string) $manager['email'], (string) $manager['name'], [
            '{customer_name}' => trim($customer->firstname . ' ' . $customer->lastname),
            '{company}' => (string) $customer->company,
            '{customer_email}' => (string) $customer->email,
            '{admin_hint}' => $this->trans('Answer on the customer page in the back office (Customers).', [], 'Modules.M4pcustomermanager.Admin'),
        ], $message, $this->trans('New message from %name%', ['%name%' => trim($customer->firstname . ' ' . $customer->lastname)], 'Modules.M4pcustomermanager.Admin'), (string) $customer->email);
    }

    /**
     * E-mails the customer about the manager's reply, with the link to the conversation.
     */
    public function notifyCustomer(Customer $customer, Employee $employee, string $message): void
    {
        if (!Configuration::get(self::CONFIG_NOTIFY) || !Validate::isEmail((string) $customer->email)) {
            return;
        }
        $name = trim($employee->firstname . ' ' . $employee->lastname);
        $this->sendMessageMail('m4p_manager_reply', (int) $customer->id_lang, (string) $customer->email, trim($customer->firstname . ' ' . $customer->lastname), [
            '{manager_name}' => $name,
            '{chat_url}' => $this->context->link->getModuleLink($this->name, 'message', [], true, (int) $customer->id_lang),
        ], $message, $this->trans('Your account manager replied', [], 'Modules.M4pcustomermanager.Shop'), '');
    }

    /**
     * @param array<string, string> $vars
     */
    private function sendMessageMail(string $template, int $idLang, string $to, string $toName, array $vars, string $message, string $subject, string $replyTo): void
    {
        $vars['{message}'] = $message;
        $vars['{message_html}'] = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        $sent = Mail::Send(
            $idLang ?: (int) Configuration::get('PS_LANG_DEFAULT'),
            $template,
            $subject,
            $vars,
            $to,
            $toName,
            null,
            null,
            null,
            null,
            _PS_MODULE_DIR_ . $this->name . '/mails/',
            false,
            null,
            null,
            $replyTo !== '' ? $replyTo : null
        );
        if (!$sent) {
            PrestaShopLogger::addLog('m4p_customermanager: the message notification could not be sent to ' . $to, 2, null, 'Customer');
        }
    }

    /**
     * Unread messages of a conversation: the manager's replies for the customer ($fromCustomer false), the customer's
     * messages for the back office ($fromCustomer true).
     */
    public function countUnread(int $idCustomer, bool $fromCustomer): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM `' . _DB_PREFIX_ . 'm4p_customer_message`
            WHERE `id_customer` = ' . $idCustomer . ' AND `from_customer` = ' . (int) $fromCustomer . ' AND `read_at` IS NULL'
        );
    }

    public function markRead(int $idCustomer, bool $fromCustomer): void
    {
        Db::getInstance()->execute(
            'UPDATE `' . _DB_PREFIX_ . 'm4p_customer_message` SET `read_at` = NOW()
            WHERE `id_customer` = ' . $idCustomer . ' AND `from_customer` = ' . (int) $fromCustomer . ' AND `read_at` IS NULL'
        );
    }

    public function deleteMessage(int $idMessage, int $idCustomer): bool
    {
        return (bool) Db::getInstance()->execute(
            'DELETE FROM `' . _DB_PREFIX_ . 'm4p_customer_message`
            WHERE `id_message` = ' . $idMessage . ' AND `id_customer` = ' . $idCustomer
        );
    }

    /**
     * The conversation on the customer page in the back office. Posting goes
     * through the module's admin controller, behind the employee session.
     */
    public function hookDisplayAdminCustomers(array $params): string
    {
        $idCustomer = (int) ($params['id_customer'] ?? 0);
        if (!$idCustomer || !$this->messagesEnabled()) {
            return '';
        }

        $unread = $this->countUnread($idCustomer, true);
        $this->markRead($idCustomer, true);
        $this->context->smarty->assign([
            'm4p_id_customer' => $idCustomer,
            'm4p_unread' => $unread,
            'm4p_messages' => $this->getMessages($idCustomer),
            'm4p_action' => $this->context->link->getAdminLink('AdminM4pCustomerMessage'),
        ]);

        return $this->display(__FILE__, 'views/templates/admin/customer_messages.tpl');
    }

    /* ---------------------------------------------------------------------
     * Configuration: display options and the managers' contact details
     * ------------------------------------------------------------------- */

    public function getContent(): string
    {
        $output = '';
        $employees = $this->getActiveEmployees();

        if (Tools::isSubmit('submitM4pCustomerManager')) {
            $this->saveSettings($employees);
            $errors = $this->saveContacts($employees);
            $output .= $errors !== []
                ? $this->displayError(implode('<br>', $errors))
                : $this->displayConfirmation($this->trans('Settings saved.', [], 'Modules.M4pcustomermanager.Admin'));
        }

        return $output . $this->renderConfigForm($employees);
    }

    /**
     * @param array<int, array<string, mixed>> $employees
     */
    private function saveSettings(array $employees): void
    {
        $idDefault = (int) Tools::getValue(self::CONFIG_DEFAULT_EMPLOYEE);
        if ($idDefault > 0 && !in_array($idDefault, array_map('intval', array_column($employees, 'id_employee')), true)) {
            $idDefault = 0;
        }
        Configuration::updateValue(self::CONFIG_DEFAULT_EMPLOYEE, $idDefault);
        Configuration::updateValue(self::CONFIG_SHOW_NAV, (int) (bool) Tools::getValue(self::CONFIG_SHOW_NAV));
        Configuration::updateValue(self::CONFIG_SHOW_MESSAGES, (int) (bool) Tools::getValue(self::CONFIG_SHOW_MESSAGES));
        Configuration::updateValue(self::CONFIG_NOTIFY, (int) (bool) Tools::getValue(self::CONFIG_NOTIFY));
    }

    /**
     * @param array<int, array<string, mixed>> $employees
     *
     * @return string[] errors
     */
    private function saveContacts(array $employees): array
    {
        $errors = [];
        $contacts = $this->getEmployeeContacts();

        foreach ($employees as $emp) {
            $id = (int) $emp['id_employee'];
            $name = trim($emp['firstname'] . ' ' . $emp['lastname']);
            $current = $contacts[$id] ?? ['phone' => '', 'email' => '', 'photo' => ''];

            $phone = trim((string) Tools::getValue('m4p_phone_' . $id));
            $email = trim((string) Tools::getValue('m4p_email_' . $id));
            if ($email !== '' && !Validate::isEmail($email)) {
                $errors[] = $this->trans('The contact e-mail of %name% is not a valid address. Correct it or leave the field empty.', ['%name%' => $name], 'Modules.M4pcustomermanager.Admin');
                $email = $current['email'];
            }

            $photo = $current['photo'];
            if (Tools::getValue('m4p_remove_photo_' . $id)) {
                M4pCustomerManagerMedia::delete($photo);
                $photo = '';
            }
            $upload = $this->uploadedFile('m4p_photo_' . $id);
            if ($upload !== null) {
                $stored = M4pCustomerManagerMedia::storeImage($upload);
                if ($stored === '') {
                    $errors[] = $this->trans('The photo of %name% was not saved. Choose a JPG, PNG or WEBP file up to 8 MB.', ['%name%' => $name], 'Modules.M4pcustomermanager.Admin');
                } else {
                    M4pCustomerManagerMedia::delete($photo);
                    $photo = $stored;
                }
            }

            Db::getInstance()->execute(
                'INSERT INTO `' . _DB_PREFIX_ . 'm4p_employee_phone` (`id_employee`, `phone`, `email`, `photo`)
                VALUES (' . $id . ', \'' . pSQL($phone) . '\', \'' . pSQL($email) . '\', \'' . pSQL($photo) . '\')
                ON DUPLICATE KEY UPDATE `phone` = VALUES(`phone`), `email` = VALUES(`email`), `photo` = VALUES(`photo`)'
            );
        }

        return $errors;
    }

    private function uploadedFile(string $field): ?string
    {
        $file = $_FILES[$field] ?? null;
        if (!$file || (int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            return null;
        }

        return (string) $file['tmp_name'];
    }

    /**
     * @param array<int, array<string, mixed>> $employees
     */
    private function renderConfigForm(array $employees): string
    {
        $yesNo = function (string $name): array {
            return [
                ['id' => $name . '_on', 'value' => 1, 'label' => $this->trans('Yes', [], 'Admin.Global')],
                ['id' => $name . '_off', 'value' => 0, 'label' => $this->trans('No', [], 'Admin.Global')],
            ];
        };

        $employeeOptions = [['id' => 0, 'name' => $this->trans('None – customers without a manager see nothing', [], 'Modules.M4pcustomermanager.Admin')]];
        foreach ($employees as $emp) {
            $employeeOptions[] = [
                'id' => (int) $emp['id_employee'],
                'name' => trim($emp['firstname'] . ' ' . $emp['lastname']) . ' (' . $emp['email'] . ')',
            ];
        }

        $settingsForm = [
            'form' => [
                'legend' => ['title' => $this->trans('Display', [], 'Modules.M4pcustomermanager.Admin'), 'icon' => 'icon-cogs'],
                'input' => [
                    [
                        'type' => 'select',
                        'name' => self::CONFIG_DEFAULT_EMPLOYEE,
                        'label' => $this->trans('Default account manager', [], 'Modules.M4pcustomermanager.Admin'),
                        'desc' => $this->trans('Shown to customers who have no manager chosen in their customer form.', [], 'Modules.M4pcustomermanager.Admin'),
                        'options' => ['query' => $employeeOptions, 'id' => 'id', 'name' => 'name'],
                    ],
                    [
                        'type' => 'switch',
                        'name' => self::CONFIG_SHOW_NAV,
                        'label' => $this->trans('Manager in the top bar', [], 'Modules.M4pcustomermanager.Admin'),
                        'desc' => $this->trans('Name, phone and e-mail of the manager at the top of every page for a signed-in customer.', [], 'Modules.M4pcustomermanager.Admin'),
                        'is_bool' => true,
                        'values' => $yesNo(self::CONFIG_SHOW_NAV),
                    ],
                    [
                        'type' => 'switch',
                        'name' => self::CONFIG_SHOW_MESSAGES,
                        'label' => $this->trans('Messages', [], 'Modules.M4pcustomermanager.Admin'),
                        'desc' => $this->trans('The customer writes to the manager from their account, the employee answers on the customer page. Turned off, both sides see no messages.', [], 'Modules.M4pcustomermanager.Admin'),
                        'is_bool' => true,
                        'values' => $yesNo(self::CONFIG_SHOW_MESSAGES),
                    ],
                    [
                        'type' => 'switch',
                        'name' => self::CONFIG_NOTIFY,
                        'label' => $this->trans('E-mail about new messages', [], 'Modules.M4pcustomermanager.Admin'),
                        'desc' => $this->trans('The manager gets an e-mail when the customer writes, the customer when the manager replies.', [], 'Modules.M4pcustomermanager.Admin'),
                        'is_bool' => true,
                        'values' => $yesNo(self::CONFIG_NOTIFY),
                    ],
                ],
                'submit' => ['title' => $this->trans('Save', [], 'Modules.M4pcustomermanager.Admin'), 'name' => 'submitM4pCustomerManager'],
            ],
        ];

        $contacts = $this->getEmployeeContacts();
        $values = [
            self::CONFIG_DEFAULT_EMPLOYEE => (int) Configuration::get(self::CONFIG_DEFAULT_EMPLOYEE),
            self::CONFIG_SHOW_NAV => (int) Configuration::get(self::CONFIG_SHOW_NAV),
            self::CONFIG_SHOW_MESSAGES => (int) Configuration::get(self::CONFIG_SHOW_MESSAGES),
            self::CONFIG_NOTIFY => (int) Configuration::get(self::CONFIG_NOTIFY),
        ];
        $inputs = [];
        foreach ($employees as $emp) {
            $id = (int) $emp['id_employee'];
            $contact = $contacts[$id] ?? ['phone' => '', 'email' => '', 'photo' => ''];
            $photo = M4pCustomerManagerMedia::imageSources($contact['photo']);

            $inputs[] = [
                'type' => 'html',
                'name' => 'm4p_heading_' . $id,
                'html_content' => '<h4>' . htmlspecialchars(trim($emp['firstname'] . ' ' . $emp['lastname']), ENT_QUOTES) . '</h4>',
            ];
            $inputs[] = [
                'type' => 'text',
                'name' => 'm4p_phone_' . $id,
                'label' => $this->trans('Phone', [], 'Modules.M4pcustomermanager.Admin'),
                'class' => 'fixed-width-xl',
            ];
            $inputs[] = [
                'type' => 'text',
                'name' => 'm4p_email_' . $id,
                'label' => $this->trans('Contact e-mail', [], 'Modules.M4pcustomermanager.Admin'),
                'desc' => $this->trans('Empty: the customer sees the login e-mail %email%.', ['%email%' => $emp['email']], 'Modules.M4pcustomermanager.Admin'),
            ];
            $inputs[] = [
                'type' => 'file',
                'name' => 'm4p_photo_' . $id,
                'label' => $this->trans('Photo', [], 'Modules.M4pcustomermanager.Admin'),
                'desc' => $this->trans('JPG, PNG or WEBP up to 8 MB, a square portrait. Without a photo the customer sees an icon.', [], 'Modules.M4pcustomermanager.Admin'),
                'image' => $photo ? '<img src="' . htmlspecialchars($photo['src'], ENT_QUOTES) . '" alt="" width="80">' : false,
            ];
            if ($photo) {
                $inputs[] = [
                    'type' => 'switch',
                    'name' => 'm4p_remove_photo_' . $id,
                    'label' => $this->trans('Remove the photo', [], 'Modules.M4pcustomermanager.Admin'),
                    'is_bool' => true,
                    'values' => $yesNo('m4p_remove_photo_' . $id),
                ];
                $values['m4p_remove_photo_' . $id] = 0;
            }
            $values['m4p_heading_' . $id] = '';
            $values['m4p_phone_' . $id] = $contact['phone'];
            $values['m4p_email_' . $id] = $contact['email'];
        }

        $contactsForm = [
            'form' => [
                'legend' => ['title' => $this->trans('Account managers', [], 'Modules.M4pcustomermanager.Admin'), 'icon' => 'icon-user'],
                'description' => $this->trans('Contact details the customer sees next to the name of their manager. Phone and photo are left out when empty.', [], 'Modules.M4pcustomermanager.Admin'),
                'input' => $inputs,
                'submit' => ['title' => $this->trans('Save', [], 'Modules.M4pcustomermanager.Admin'), 'name' => 'submitM4pCustomerManager'],
            ],
        ];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->name_controller = $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->currentIndex = AdminController::$currentIndex . '&configure=' . $this->name;
        $helper->submit_action = 'submitM4pCustomerManager';
        $helper->fields_value = $values;

        return $helper->generateForm([$settingsForm, $contactsForm]);
    }

    public function messagesEnabled(): bool
    {
        return (bool) Configuration::get(self::CONFIG_SHOW_MESSAGES);
    }

    /**
     * Path of the theme's SVG icon partial, '' when the theme has none.
     */
    private function iconTemplate(): string
    {
        return $this->context->smarty->templateExists('_partials/icon.tpl') ? '_partials/icon.tpl' : '';
    }

    /* ---------------------------------------------------------------------
     * Helpers
     * ------------------------------------------------------------------- */

    /**
     * @return array<int, array<string, mixed>>
     */
    private function getActiveEmployees(): array
    {
        $rows = Db::getInstance()->executeS(
            'SELECT `id_employee`, `firstname`, `lastname`, `email`
            FROM `' . _DB_PREFIX_ . 'employee`
            WHERE `active` = 1
            ORDER BY `lastname` ASC, `firstname` ASC'
        );

        return is_array($rows) ? $rows : [];
    }

    /**
     * @return array<int, array{phone: string, email: string, photo: string}>
     */
    private function getEmployeeContacts(): array
    {
        $rows = Db::getInstance()->executeS('SELECT `id_employee`, `phone`, `email`, `photo` FROM `' . _DB_PREFIX_ . 'm4p_employee_phone`');
        $map = [];
        foreach ((array) $rows as $r) {
            $map[(int) $r['id_employee']] = [
                'phone' => (string) $r['phone'],
                'email' => (string) $r['email'],
                'photo' => (string) $r['photo'],
            ];
        }

        return $map;
    }

    private function getEmployeeIdForCustomer(int $idCustomer): int
    {
        return (int) Db::getInstance()->getValue(
            'SELECT `id_employee` FROM `' . _DB_PREFIX_ . 'm4p_customer_manager` WHERE `id_customer` = ' . $idCustomer
        );
    }

    /**
     * The employee looking after the customer: the one chosen in the customer form, otherwise the
     * default manager from the module configuration; 0 when there is none.
     */
    public function getManagerEmployeeId(int $idCustomer): int
    {
        $idEmployee = $this->getEmployeeIdForCustomer($idCustomer);

        return $idEmployee > 0 ? $idEmployee : (int) Configuration::get(self::CONFIG_DEFAULT_EMPLOYEE);
    }

    /**
     * The manager as the customer sees them; e-mail is the contact e-mail, or the login e-mail when
     * the contact one is empty. Photo holds 'src' and 'formats' (see M4pCustomerManagerMedia), or is empty.
     *
     * @return array{firstname: string, lastname: string, name: string, email: string, phone: string, photo: array<string, mixed>}|null
     */
    public function getManagerForCustomer(int $idCustomer): ?array
    {
        $idEmployee = $this->getManagerEmployeeId($idCustomer);
        if ($idEmployee <= 0) {
            return null;
        }

        $row = Db::getInstance()->getRow(
            'SELECT e.`firstname`, e.`lastname`, e.`email` AS login_email,
                COALESCE(p.`phone`, \'\') AS phone, COALESCE(p.`email`, \'\') AS email, COALESCE(p.`photo`, \'\') AS photo
            FROM `' . _DB_PREFIX_ . 'employee` e
            LEFT JOIN `' . _DB_PREFIX_ . 'm4p_employee_phone` p ON p.`id_employee` = e.`id_employee`
            WHERE e.`id_employee` = ' . $idEmployee . ' AND e.`active` = 1'
        );

        $email = $row ? ((string) $row['email'] ?: (string) $row['login_email']) : '';
        if ($email === '') {
            return null;
        }

        return [
            'firstname' => (string) $row['firstname'],
            'lastname' => (string) $row['lastname'],
            'name' => trim($row['firstname'] . ' ' . $row['lastname']),
            'email' => $email,
            'phone' => (string) $row['phone'],
            'photo' => M4pCustomerManagerMedia::imageSources((string) $row['photo']),
        ];
    }
}
