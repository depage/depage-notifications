<?php

use PHPUnit\Framework\TestCase;

/**
 * General tests for the notification class.
 *
 * Most tests need a database and are skipped when none is reachable.
 * See Tests/Bootstrap.php for how to point the suite at a database.
 **/
class NotificationTest extends TestCase
{
    protected ?\Depage\Db\Pdo $pdo = null;

    // {{{ setUp()
    public function setUp(): void
    {
        // most tests need a database, but not all of them, so the connection
        // is only requested by the ones that do
        $this->pdo = null;
    }
    // }}}

    // {{{ requireDatabase()
    /**
     * @brief requireDatabase
     *
     * connects to the test database and creates the tables the notifications
     * reference, skipping the test when no database is reachable
     *
     * @return void
     **/
    protected function requireDatabase()
    {
        $this->pdo = depage_test_pdo('dp');

        if ($this->pdo === null) {
            depage_test_require_database();
            $this->markTestSkipped('no test database available');
        }

        $this->createTables();
    }
    // }}}
    // {{{ tearDown()
    public function tearDown(): void
    {
        if ($this->pdo !== null) {
            $this->pdo->query("DROP TABLE IF EXISTS `dp_notifications`");
            $this->pdo->query("DROP TABLE IF EXISTS `dp_subtasks`");
            $this->pdo->query("DROP TABLE IF EXISTS `dp_tasks`");
            $this->pdo->query("DROP TABLE IF EXISTS `dp_auth_sessions`");
            $this->pdo->query("DROP TABLE IF EXISTS `dp_auth_user`");
        }
    }
    // }}}

    // {{{ createTables()
    /**
     * @brief createTables
     *
     * creates the tables the notifications reference
     *
     * @return void
     **/
    protected function createTables()
    {
        $this->pdo->query("DROP TABLE IF EXISTS `dp_notifications`");
        $this->pdo->query("DROP TABLE IF EXISTS `dp_subtasks`");
        $this->pdo->query("DROP TABLE IF EXISTS `dp_tasks`");
        $this->pdo->query("DROP TABLE IF EXISTS `dp_auth_sessions`");
        $this->pdo->query("DROP TABLE IF EXISTS `dp_auth_user`");

        $this->pdo->query(
            "CREATE TABLE `dp_auth_user` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(255) DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $this->pdo->query(
            "CREATE TABLE `dp_auth_sessions` (
                `sid` varchar(32) NOT NULL DEFAULT '',
                `userId` int(11) unsigned DEFAULT NULL,
                PRIMARY KEY (`sid`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $this->pdo->query(
            "CREATE TABLE `dp_notifications` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `sid` varchar(32) DEFAULT NULL,
                `uid` int(11) unsigned DEFAULT NULL,
                `tag` varchar(255) NOT NULL DEFAULT '',
                `title` varchar(255) NOT NULL DEFAULT '',
                `message` longblob NOT NULL DEFAULT '',
                `options` longblob NOT NULL DEFAULT '',
                `delivery` varchar(255) NOT NULL DEFAULT ',notification,',
                `date` datetime DEFAULT NULL,
                PRIMARY KEY (`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        // MailDelivery queues its work as a depage/tasks task, so the mail
        // delivery tests need the task tables as well. The columns follow the
        // 2.5.0 schema, which is what depage/tasks writes.
        $this->pdo->query(
            "CREATE TABLE `dp_tasks` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `name` varchar(255) DEFAULT NULL,
                `projectName` varchar(35) DEFAULT NULL,
                `status` enum('generating', 'done', 'failed') DEFAULT 'generating',
                `timeAdded` datetime NOT NULL,
                `timeStarted` datetime DEFAULT NULL,
                `timeScheduled` datetime DEFAULT NULL,
                PRIMARY KEY (`id`),
                KEY `secondary` (`name`, `status`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );

        $this->pdo->query(
            "CREATE TABLE `dp_subtasks` (
                `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
                `taskId` int(11) unsigned NOT NULL,
                `dependsOn` int(11) DEFAULT NULL,
                `name` varchar(255) NOT NULL DEFAULT '',
                `status` enum('done', 'failed') DEFAULT NULL,
                `retries` int(11) NOT NULL DEFAULT 0,
                `errorMessage` text NOT NULL DEFAULT '',
                `php` longblob NOT NULL,
                PRIMARY KEY (`id`),
                KEY `taskId` (`taskId`),
                KEY `status` (`status`),
                CONSTRAINT `dp_subtasks_ibfk_1` FOREIGN KEY (`taskId`)
                    REFERENCES `dp_tasks` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    }
    // }}}

    // {{{ testFields()
    public function testFields()
    {
        // the delivery column is part of the entity definition and defaults to
        // the notification delivery method
        $defaults = (new \ReflectionClass(\Depage\Notifications\Notification::class))
            ->getStaticPropertyValue('fields');

        $this->assertArrayHasKey('delivery', $defaults);
        $this->assertSame(",notification,", $defaults['delivery']);
    }
    // }}}
    // {{{ testExtendsPdoEntity()
    public function testExtendsPdoEntity()
    {
        $this->assertTrue(
            is_subclass_of(\Depage\Notifications\Notification::class, \Depage\Entity\PdoEntity::class)
        );
    }
    // }}}
    // {{{ testJsonSerializable()
    public function testJsonSerializable()
    {
        $this->assertTrue(
            is_subclass_of(\Depage\Notifications\Notification::class, \JsonSerializable::class)
        );
    }
    // }}}
    // {{{ testJsonSerializePayload()
    public function testJsonSerializePayload()
    {
        // the payload does not touch the database, so use a stub pdo
        $notification = new \Depage\Notifications\Notification($this->stubPdo());
        $notification->setData([
            'tag' => 'depage.test',
            'title' => 'a title',
            'message' => 'a message',
            'options' => '',
            'date' => '2026-12-05 12:00:00',
        ]);

        $json = json_decode(json_encode($notification), true);

        // the payload carries a type so that clients can tell it apart from
        // other websocket messages, and hides the internal id/uid/sid
        $this->assertSame("notification", $json['type']);
        $this->assertSame('depage.test', $json['tag']);
        $this->assertSame('a title', $json['title']);
        $this->assertSame('a message', $json['message']);
        $this->assertArrayNotHasKey('id', $json);
        $this->assertArrayNotHasKey('uid', $json);
        $this->assertArrayNotHasKey('sid', $json);
    }
    // }}}

    // {{{ stubPdo()
    /**
     * @brief stubPdo
     *
     * builds a Depage\Db\Pdo without connecting, for tests that only need
     * the object for its constructor type hint
     *
     * @return \Depage\Db\Pdo
     **/
    protected function stubPdo()
    {
        $class = new ReflectionClass(\Depage\Db\Pdo::class);
        $pdo = $class->newInstanceWithoutConstructor();

        $prefix = $class->getProperty('prefix');
        $prefix->setValue($pdo, 'dp');

        return $pdo;
    }
    // }}}
    // {{{ testSaveAndLoad()
    public function testSaveAndLoad()
    {
        $this->requireDatabase();

        $notification = new \Depage\Notifications\Notification($this->pdo);
        $notification->setData([
            'sid' => 'abc123',
            'tag' => 'depage.test',
            'title' => 'hello',
            'message' => 'world',
        ]);
        $notification->save();

        $loaded = \Depage\Notifications\Notification::loadBySid($this->pdo, 'abc123');

        $this->assertCount(1, $loaded);
        $this->assertSame('hello', $loaded[0]->title);
        $this->assertSame('world', $loaded[0]->message);
    }
    // }}}
    // {{{ testLoadByDelivery()
    public function testLoadByDelivery()
    {
        $this->requireDatabase();

        $notification = new \Depage\Notifications\Notification($this->pdo);
        $notification->setData([
            'sid' => 'abc123',
            'tag' => 'depage.test',
            'title' => 'mail me',
            'message' => 'please',
        ]);
        $notification->addDelivery("mail");
        $notification->save();

        $loaded = \Depage\Notifications\Notification::loadByDelivery($this->pdo, "mail");

        $this->assertCount(1, $loaded);
    }
    // }}}
    // {{{ testDelivered()
    public function testDelivered()
    {
        $this->requireDatabase();

        $notification = new \Depage\Notifications\Notification($this->pdo);
        $notification->setData([
            'sid' => 'abc123',
            'tag' => 'depage.test',
            'title' => 'hello',
            'message' => 'world',
        ]);
        $notification->addDelivery("mail");
        $notification->save();

        $loaded = \Depage\Notifications\Notification::loadByDelivery($this->pdo, "mail");
        $loaded[0]->delivered("notification");

        // the notification delivery was removed, mail is still pending
        $this->assertCount(1, \Depage\Notifications\Notification::loadByDelivery($this->pdo, "mail"));
    }
    // }}}
    // {{{ testDeliveredDeletesLastMethod()
    public function testDeliveredDeletesLastMethod()
    {
        $this->requireDatabase();

        $notification = new \Depage\Notifications\Notification($this->pdo);
        $notification->setData([
            'sid' => 'abc123',
            'tag' => 'depage.test',
            'title' => 'hello',
            'message' => 'world',
        ]);
        $notification->save();

        $loaded = \Depage\Notifications\Notification::loadBySid($this->pdo, 'abc123');
        $loaded[0]->delivered("notification");

        // no delivery methods left, so the notification is deleted
        $this->assertCount(0, \Depage\Notifications\Notification::loadBySid($this->pdo, 'abc123'));
    }
    // }}}
    // {{{ testLoadByDeliveryHonoursLimit()
    public function testLoadByDeliveryHonoursLimit()
    {
        $this->requireDatabase();

        for ($i = 0; $i < 3; $i++) {
            $notification = new \Depage\Notifications\Notification($this->pdo);
            $notification->setData([
                'sid' => "abc12$i",
                'tag' => 'depage.test',
                'title' => "hello $i",
                'message' => 'world',
            ]);
            $notification->addDelivery("mail");
            $notification->save();
        }

        // loadByDelivery() forwards its $count to loadBy(), which used to
        // drop it on the floor because the parameter was missing from the
        // signature, so the limit was never applied
        $this->assertCount(2, \Depage\Notifications\Notification::loadByDelivery($this->pdo, "mail", 2));
        $this->assertCount(3, \Depage\Notifications\Notification::loadByDelivery($this->pdo, "mail"));
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
