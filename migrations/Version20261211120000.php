<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Sulu 2.6 -> 3.0, part 1: the statements Doctrine cannot derive on its own.
 *
 * Taken from sulu/sulu UPGRADE-3.x.md (3.0.0 and 3.0.2). Has to run before part 2
 * (Version20261211120100), which creates the tables of the new content storage.
 */
final class Version20261211120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Sulu 3.0 part 1: keep old routes, move media type, drop removed tables, rename permission contexts.';
    }

    public function up(Schema $schema): void
    {
        // RouteBundle: the content migration reads the old routes from ro_routes_old.
        $this->addSql('ALTER TABLE ro_routes RENAME TO ro_routes_old');

        // MediaBundle: unused tables removed, media type moved onto me_media as a string.
        $this->addSql('ALTER TABLE me_file_version_content_languages DROP FOREIGN KEY FK_F3FD652C911ADE33');
        $this->addSql('ALTER TABLE me_file_version_publish_languages DROP FOREIGN KEY FK_195DAB3C911ADE33');
        $this->addSql('DROP TABLE me_file_version_content_languages');
        $this->addSql('DROP TABLE me_file_version_publish_languages');
        $this->addSql('ALTER TABLE me_media ADD COLUMN type VARCHAR(10) DEFAULT NULL');
        $this->addSql('UPDATE me_media m JOIN me_media_types mt ON mt.id = m.idMediaTypes SET m.type = mt.name');
        $this->addSql('ALTER TABLE me_media DROP FOREIGN KEY FK_A694E57284671716');
        $this->addSql('DROP TABLE me_media_types');
        $this->addSql('DROP INDEX IDX_A694E57284671716 ON me_media');
        $this->addSql('ALTER TABLE me_media MODIFY type VARCHAR(10) NOT NULL');
        $this->addSql('ALTER TABLE me_media DROP idMediaTypes');
        $this->addSql('CREATE INDEX IDX_A694E5728CDE5729 ON me_media (type)');

        // CategoryBundle: CategoryMeta removed.
        $this->addSql('ALTER TABLE ca_category_meta DROP FOREIGN KEY FK_2575BBB0B8075882');
        $this->addSql('DROP TABLE ca_category_meta');

        // SecurityBundle: SecurityType, groups and user groups removed.
        $this->addSql('ALTER TABLE se_roles DROP FOREIGN KEY FK_13B749A0D02106C0');
        $this->addSql('DROP TABLE se_security_types');
        $this->addSql('DROP INDEX IDX_13B749A0D02106C0 ON se_roles');
        $this->addSql('ALTER TABLE se_roles DROP idSecurityTypes');
        $this->addSql('ALTER TABLE se_group_roles DROP FOREIGN KEY FK_9713F725937C91EA');
        $this->addSql('ALTER TABLE se_group_roles DROP FOREIGN KEY FK_9713F725A1FA6DDA');
        $this->addSql('ALTER TABLE se_groups DROP FOREIGN KEY FK_231E44EC30D07CD5');
        $this->addSql('ALTER TABLE se_groups DROP FOREIGN KEY FK_231E44ECBF274AB0');
        $this->addSql('ALTER TABLE se_groups DROP FOREIGN KEY FK_231E44ECDBF11E1D');
        $this->addSql('ALTER TABLE se_user_groups DROP FOREIGN KEY FK_E43ED0C8347E6F4');
        $this->addSql('ALTER TABLE se_user_groups DROP FOREIGN KEY FK_E43ED0C8937C91EA');
        $this->addSql('DROP TABLE se_group_roles');
        $this->addSql('DROP TABLE se_groups');
        $this->addSql('DROP TABLE se_user_groups');

        // Permission contexts renamed.
        $this->addSql("UPDATE se_permissions SET context = 'sulu.article.articles' WHERE context = 'sulu.modules.articles'");
        $this->addSql("UPDATE se_permissions SET context = 'sulu.snippet.snippets' WHERE context = 'sulu.global.snippets'");

        // List settings of the old page, snippet and article lists reference columns that no longer exist.
        $this->addSql("DELETE FROM se_user_settings WHERE settingsKey LIKE 'sulu_admin.list_store.articles%'");
        $this->addSql("DELETE FROM se_user_settings WHERE settingsKey LIKE 'sulu_admin.list_store.snippets%'");
        $this->addSql("DELETE FROM se_user_settings WHERE settingsKey LIKE 'sulu_admin.list_store.pages%'");
    }

    public function down(Schema $schema): void
    {
        $this->throwIrreversibleMigrationException('Restore the database backup taken before the Sulu 3.0 upgrade.');
    }
}
