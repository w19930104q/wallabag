<?php

namespace Application\Migrations;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Wallabag\Doctrine\WallabagMigration;

final class Version20261202120000 extends WallabagMigration
{
    public function getDescription(): string
    {
        return 'Add import_message_tracker table for idempotent queue processing';
    }

    public function up(Schema $schema): void
    {
        $table = $this->getTable('import_message_tracker');
        $user = $this->getTable('user');
        $userIdFk = $this->getForeignKeyName('import_message_tracker', 'user_id');
        $idxUserHashedUrl = $this->getIndexName('import_message_tracker', ['user_id', 'hashed_url']);
        $idxUserStatus = $this->getIndexName('import_message_tracker', ['user_id', 'status']);

        if ($this->platform instanceof SqlitePlatform) {
            $this->addSql(<<<SQL
                CREATE TABLE $table (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    user_id INTEGER NOT NULL,
                    hashed_url VARCHAR(40) NOT NULL,
                    url CLOB DEFAULT NULL,
                    status VARCHAR(20) DEFAULT 'pending' NOT NULL,
                    attempts INT DEFAULT 0 NOT NULL,
                    message CLOB DEFAULT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    CONSTRAINT $userIdFk FOREIGN KEY (user_id) REFERENCES $user (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE
                )
            SQL);
        } elseif ($this->platform instanceof MySQLPlatform) {
            $this->addSql(<<<SQL
                CREATE TABLE $table (
                    id INT AUTO_INCREMENT NOT NULL,
                    user_id INT NOT NULL,
                    hashed_url VARCHAR(40) NOT NULL,
                    url LONGTEXT DEFAULT NULL,
                    status VARCHAR(20) DEFAULT 'pending' NOT NULL,
                    attempts INT DEFAULT 0 NOT NULL,
                    message LONGTEXT DEFAULT NULL,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    PRIMARY KEY (id),
                    CONSTRAINT $userIdFk FOREIGN KEY (user_id) REFERENCES $user (id) ON DELETE CASCADE
                ) DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE = InnoDB
            SQL);
        } elseif ($this->platform instanceof PostgreSQLPlatform) {
            $this->addSql(<<<SQL
                CREATE TABLE $table (
                    id SERIAL NOT NULL,
                    user_id INT NOT NULL,
                    hashed_url VARCHAR(40) NOT NULL,
                    url TEXT DEFAULT NULL,
                    status VARCHAR(20) DEFAULT 'pending' NOT NULL,
                    attempts INT DEFAULT 0 NOT NULL,
                    message TEXT DEFAULT NULL,
                    created_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    updated_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                    PRIMARY KEY (id),
                    CONSTRAINT $userIdFk FOREIGN KEY (user_id) REFERENCES $user (id) ON DELETE CASCADE
                )
            SQL);
        } else {
            throw new \RuntimeException('Unsupported database platform.');
        }

        $this->addSql("CREATE INDEX $idxUserHashedUrl ON $table (user_id, hashed_url)");
        $this->addSql("CREATE INDEX $idxUserStatus ON $table (user_id, status)");
    }

    public function down(Schema $schema): void
    {
        $table = $this->getTable('import_message_tracker');

        switch (true) {
            case $this->platform instanceof MySQLPlatform:
            case $this->platform instanceof PostgreSQLPlatform:
                $this->addSql("DROP TABLE $table");
                break;
            case $this->platform instanceof SqlitePlatform:
                $this->addSql("DROP TABLE $table");
                break;
            default:
                $this->abortIf(true, 'Unsupported database platform.');
        }
    }
}
