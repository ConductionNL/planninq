<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

use OCP\Util;

$appId = OCA\Planninq\AppInfo\Application::APP_ID;
// The library stylesheet (css/nextcloud-vue.css, copied by webpack's
// LibraryStylesheetCopy): the settings bundle does not inline it, so without
// this link the shell's board look and the underline tab strip draw as
// unstyled buttons (admin-settings-tabs, board PlBeheer).
Util::addStyle($appId, 'nextcloud-vue');
Util::addScript($appId, $appId . '-settings');
?>
<div id="planninq-settings"></div>
