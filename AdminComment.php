<?php
/*************************************************************************************/
/*      This file is part of the Thelia package.                                     */
/*                                                                                   */
/*      Copyright (c) OpenStudio                                                     */
/*      email : dev@thelia.net                                                       */
/*      web : http://www.thelia.net                                                  */
/*                                                                                   */
/*      For the full copyright and license information, please view the LICENSE.txt  */
/*      file that was distributed with this source code.                             */
/*************************************************************************************/

namespace AdminComment;

use Propel\Runtime\Connection\ConnectionInterface;
use Propel\Runtime\Propel;
use Symfony\Component\DependencyInjection\Loader\Configurator\ServicesConfigurator;
use Thelia\Core\Install\Database;
use Thelia\Module\BaseModule;

class AdminComment extends BaseModule
{
    const MESSAGE_DOMAIN = 'admincomment';

    public const ELEMENT_INDEX = 'idx_admin_comment_element';

    public function postActivation(?ConnectionInterface $con = null): void
    {
        // Table existence is probed via raw SQL so the method stays usable
        // before the Propel classes for this module are generated (which only
        // happens after the first cache warm-up that follows activation).
        $wrapped = $con->getWrappedConnection();
        $stmt = $wrapped->query("SHOW TABLES LIKE 'admin_comment'");
        if ($stmt->fetchColumn() === false) {
            $database = new Database($wrapped);
            $database->insertSql(null, [__DIR__ . DS . 'Config' . DS . 'thelia.sql']);
        }
    }

    /**
     * The comments of an element are read by element_key and element_id, on every row of the order list:
     * a table created before 3.1.0 has no index on them. Called once the update transaction is committed,
     * as CREATE INDEX commits implicitly; idempotent.
     */
    public function postUpdate(string $currentVersion, string $newVersion): void
    {
        self::addElementIndex(Propel::getConnection());
    }

    public static function addElementIndex(ConnectionInterface $connection): void
    {
        $statement = $connection->prepare('SHOW INDEX FROM `admin_comment` WHERE Key_name = ?');
        $statement->execute([self::ELEMENT_INDEX]);
        if (false !== $statement->fetch()) {
            return;
        }

        $connection->exec('CREATE INDEX `' . self::ELEMENT_INDEX . '` ON `admin_comment` (`element_key`, `element_id`)');
    }

    public static function configureServices(ServicesConfigurator $servicesConfigurator): void
    {
        $servicesConfigurator->load(self::getModuleCode().'\\', __DIR__)
            ->exclude([__DIR__ . '/I18n/*', __DIR__ . '/Config/**/*.php', __DIR__ . '/Tests/*', __DIR__ . '/AdminComment.php'])
            ->autowire(true)
            ->autoconfigure(true);
    }
}
