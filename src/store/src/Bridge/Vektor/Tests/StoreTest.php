<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Symfony\AI\Store\Bridge\Vektor\Tests;

use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Vector\Vector;
use Symfony\AI\Store\Bridge\Vektor\Store;
use Symfony\AI\Store\Document\VectorDocument;
use Symfony\AI\Store\Exception\InvalidArgumentException;
use Symfony\AI\Store\Query\VectorQuery;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Uid\Uuid;

final class StoreTest extends TestCase
{
    public function testStoreCannotSetupWithOptions()
    {
        $store = new Store(sys_get_temp_dir());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No supported options.');
        $this->expectExceptionCode(0);
        $store->setup([
            'foo' => 'bar',
        ]);
    }

    public function testStoreCannotDropUndefinedDirectory()
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())->method('exists')->willReturn(false);
        $filesystem->expects($this->never())->method('remove');

        $store = new Store(sys_get_temp_dir(), filesystem: $filesystem);

        $store->drop();
    }

    public function testStoreCanDropExistingDirectory()
    {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects($this->once())->method('exists')->willReturn(true);
        $filesystem->expects($this->once())->method('remove');

        $store = new Store(sys_get_temp_dir(), filesystem: $filesystem);

        $store->drop();
    }

    public function testStoreCanOptimize()
    {
        $store = new Store(sys_get_temp_dir(), 3);
        $store->setup();

        $store->drop([
            'optimize' => true,
        ]);

        $results = $store->query(new VectorQuery(new Vector([0.1, 0.2, 0.3])));

        $this->assertCount(0, iterator_to_array($results));

        $store->drop();
    }

    public function testStoreCannotClearWithOptions()
    {
        $store = new Store(sys_get_temp_dir());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('No supported options.');
        $this->expectExceptionCode(0);
        $store->clear([
            'foo' => 'bar',
        ]);
    }

    public function testStoreCanClearAndStaysUsable()
    {
        $store = new Store(sys_get_temp_dir(), 3);
        $store->setup();

        $store->add([
            new VectorDocument(Uuid::v4(), new Vector([0.1, 0.2, 0.3])),
        ]);

        $store->clear();

        $this->assertCount(0, iterator_to_array($store->query(new VectorQuery(new Vector([0.1, 0.2, 0.3])))));

        $store->add([
            new VectorDocument(Uuid::v4(), new Vector([0.4, 0.5, 0.6])),
        ]);

        $this->assertCount(1, iterator_to_array($store->query(new VectorQuery(new Vector([0.4, 0.5, 0.6])))));

        $store->drop();
    }

    public function testStoreCanAddThenSearch()
    {
        $store = new Store(sys_get_temp_dir(), 3);
        $store->setup();

        $store->add([
            new VectorDocument(Uuid::v4(), new Vector([0.1, 0.2, 0.3])),
        ]);

        $results = $store->query(new VectorQuery(new Vector([0.1, 0.2, 0.3])));

        $this->assertCount(1, iterator_to_array($results));

        $store->drop();
    }

    public function testStoreReturnsAsManyResultsAsTheLimit()
    {
        $store = new Store(sys_get_temp_dir(), 3);
        $store->setup();

        $store->add([
            new VectorDocument(Uuid::v4(), new Vector([0.1, 0.2, 0.3])),
            new VectorDocument(Uuid::v4(), new Vector([0.4, 0.5, 0.6])),
            new VectorDocument(Uuid::v4(), new Vector([0.7, 0.8, 0.9])),
        ]);

        $results = $store->query(new VectorQuery(new Vector([0.1, 0.2, 0.3])), ['limit' => 2]);

        $this->assertCount(2, iterator_to_array($results));

        $store->drop();
    }

    public function testStoresKeepTheirOwnDirectoryAndDimensions()
    {
        $directory = sys_get_temp_dir().'/vektor-'.Uuid::v4()->toRfc4122();
        $first = new Store($directory.'/first', 3);
        $second = new Store($directory.'/second', 4);
        $firstId = Uuid::v4()->toRfc4122();
        $secondId = Uuid::v4()->toRfc4122();
        $removedId = Uuid::v4()->toRfc4122();

        try {
            $first->setup();
            $second->setup();

            $first->add(new VectorDocument($firstId, new Vector([0.1, 0.2, 0.3])));
            $second->add([
                new VectorDocument($secondId, new Vector([0.1, 0.2, 0.3, 0.4])),
                new VectorDocument($removedId, new Vector([0.4, 0.3, 0.2, 0.1])),
            ]);
            $second->remove($removedId);

            $this->assertCount(1, $first);
            $this->assertCount(1, $second);
            $firstResults = iterator_to_array($first->query(new VectorQuery(new Vector([0.1, 0.2, 0.3]))));
            $secondResults = iterator_to_array($second->query(new VectorQuery(new Vector([0.1, 0.2, 0.3, 0.4]))));
            $this->assertCount(1, $firstResults);
            $this->assertCount(1, $secondResults);
            $this->assertSame($firstId, $firstResults[0]->getId());
            $this->assertSame($secondId, $secondResults[0]->getId());

            $first->remove($firstId);
            $this->assertCount(0, $first);
            $this->assertCount(1, $second);
            $secondContents = file_get_contents($directory.'/second/vektor/vector.bin');

            $first->drop(['optimize' => true]);

            $this->assertSame($secondContents, file_get_contents($directory.'/second/vektor/vector.bin'));
            $this->assertCount(1, $second);
        } finally {
            (new Filesystem())->remove($directory);
        }
    }

    public function testCountReturnsDocumentCount()
    {
        $store = new Store(sys_get_temp_dir(), 3);
        $store->setup();

        $this->assertCount(0, $store);

        $store->add([
            new VectorDocument(Uuid::v4(), new Vector([0.1, 0.2, 0.3])),
            new VectorDocument(Uuid::v4(), new Vector([0.4, 0.5, 0.6])),
        ]);

        $this->assertCount(2, $store);

        $store->drop();
    }
}
