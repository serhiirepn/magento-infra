<?php
/**
 * PostgreSQL database adapter for Magento
 */
namespace Harbuz\TestFramework\Db;

/**
 * Cleanup and dump/restore of the PostgreSQL integration test database, with psql, pg_dump and pg_restore
 *
 * Counterpart of \Magento\TestFramework\Db\Mysql. The password goes through a password file in the test
 * temporary directory, so that it is not in the logged commands. Every command first checks that it is not
 * run on the dev database.
 */
class Pgsql extends \Magento\TestFramework\Db\AbstractDb
{
    public const DEFAULT_PORT = 5432;

    /**
     * Databases the test framework must never change
     */
    private const PROTECTED_DATABASES = ['db', 'postgres', 'template0', 'template1'];

    /**
     * @var int
     */
    private $port;

    /**
     * @var string
     */
    private $dumpFile;

    /**
     * @var string
     */
    private $passFile;

    /**
     * @inheritdoc
     */
    public function __construct($host, $user, $password, $schema, $varPath, \Magento\Framework\Shell $shell)
    {
        parent::__construct($host, $user, $password, $schema, $varPath, $shell);
        $this->port = self::DEFAULT_PORT;
        if (strpos($this->_host, ':') !== false) {
            [$this->_host, $port] = explode(':', $this->_host, 2);
            $this->port = (int)$port;
        }
        $this->dumpFile = $this->_varPath . '/setup_dump_' . $this->_schema . '.pgdump';
        $this->passFile = rtrim($this->_varPath, '\\/') . '/pgpass';
        if (in_array($this->_schema, self::PROTECTED_DATABASES, true)) {
            throw new \LogicException("Integration tests must not use the database '{$this->_schema}'");
        }
    }

    /**
     * Remove all DB objects: the public schema is recreated
     */
    public function cleanup()
    {
        $this->psql('DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public');
    }

    /**
     * @inheritdoc
     */
    protected function getSetupDbDumpFilename()
    {
        return $this->dumpFile;
    }

    /**
     * @inheritdoc
     */
    public function isDbDumpExists()
    {
        return file_exists($this->getSetupDbDumpFilename());
    }

    /**
     * @inheritdoc
     */
    public function storeDbDump()
    {
        $this->assertTestDatabase();
        $this->_shell->execute(
            'PGPASSFILE=%s pg_dump --host=%s --port=%s --username=%s --format=custom --no-owner --file=%s %s',
            [$this->getPassFile(), $this->_host, $this->port, $this->_user, $this->dumpFile, $this->_schema]
        );
    }

    /**
     * @inheritdoc
     */
    public function restoreFromDbDump()
    {
        if (!$this->isDbDumpExists()) {
            throw new \LogicException('DB dump file does not exist: ' . $this->getSetupDbDumpFilename());
        }
        $this->cleanup();
        $this->_shell->execute(
            'PGPASSFILE=%s pg_restore --host=%s --port=%s --username=%s --no-owner --exit-on-error --dbname=%s %s',
            [$this->getPassFile(), $this->_host, $this->port, $this->_user, $this->_schema, $this->dumpFile]
        );
    }

    /**
     * @inheritdoc
     */
    public function getVendorName()
    {
        return 'pgsql';
    }

    /**
     * Run SQL in the test database, after checking that the connection really is to it
     *
     * @param string $sql
     * @return void
     */
    private function psql(string $sql): void
    {
        $this->assertTestDatabase();
        $this->_shell->execute(
            'PGPASSFILE=%s psql --host=%s --port=%s --username=%s --dbname=%s -v ON_ERROR_STOP=1 -qAt -c %s',
            [$this->getPassFile(), $this->_host, $this->port, $this->_user, $this->_schema, $sql]
        );
    }

    /**
     * Throw unless the server confirms the connection is to the test database (config values are not proof)
     *
     * @return void
     */
    private function assertTestDatabase(): void
    {
        $current = trim((string)$this->_shell->execute(
            'PGPASSFILE=%s psql --host=%s --port=%s --username=%s --dbname=%s -qAt -c %s',
            [$this->getPassFile(), $this->_host, $this->port, $this->_user, $this->_schema,
                'SELECT current_database()']
        ));
        if ($current !== $this->_schema || in_array($current, self::PROTECTED_DATABASES, true)) {
            throw new \LogicException("Refusing to change the database '{$current}'");
        }
    }

    /**
     * Password file of libpq, out of the logged commands
     *
     * @return string
     */
    private function getPassFile(): string
    {
        if (!file_exists($this->passFile)) {
            $this->assertVarPathWritable();
            $escape = fn ($value) => addcslashes((string)$value, ':\\');
            file_put_contents($this->passFile, '*:*:*:' . $escape($this->_user) . ':' . $escape($this->_password));
            chmod($this->passFile, 0600);
        }
        return $this->passFile;
    }
}
