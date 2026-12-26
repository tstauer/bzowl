<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use finfo;
use InvalidArgumentException;
use League\Flysystem\FilesystemOperator;
use SplObjectStorage;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Fetches the pictures of the old website into our own storage. One that is
 * gone stops nothing: its player or team can upload it again.
 */
final readonly class PictureImport
{
    /** As the forms for a picture have it (UserEditType, TeamEditType). */
    private const int MAX_BYTES = 2 * 1024 * 1024;
    private const array ENDINGS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** So many at once. */
    private const int BATCH = 20;

    public function __construct(
        private HttpClientInterface $httpClient,
        private FilesystemOperator $avatarStorage,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param list<OldPicture> $pictures
     * @param string|null      $website  such as "https://www.example.org": then each address is a path there
     *
     * @return array<string, OldPicture> file name in our storage => picture
     */
    public function fetch(array $pictures, ?string $website, ImportReport $report): array
    {
        $fetched = [];
        foreach (array_chunk($pictures, self::BATCH) as $batch) {
            $fetched += $this->fetchAtOnce($batch, $website, $report);
        }
        $report->count('Pictures', count($pictures), count($fetched));

        return $fetched;
    }

    /** @param array<string, OldPicture> $fetched */
    public function assign(array $fetched): void
    {
        foreach ($fetched as $file => $picture) {
            $this->entityManager->createQuery(sprintf('UPDATE %s e SET e.avatarFilename = :file WHERE e.id = :id', $picture->class))
                ->execute(['file' => $file, 'id' => $picture->id]);
        }
    }

    /** @param array<string, OldPicture> $fetched */
    public function remove(array $fetched): void
    {
        foreach (array_keys($fetched) as $file) {
            $this->avatarStorage->delete($file);
        }
    }

    /**
     * @param list<OldPicture> $pictures
     *
     * @return array<string, OldPicture>
     */
    private function fetchAtOnce(array $pictures, ?string $website, ImportReport $report): array
    {
        // Players typed the other addresses in themselves: none may lead into the network of our server.
        $client = $website === null ? new NoPrivateNetworkHttpClient($this->httpClient) : $this->httpClient;
        $fetched = [];
        $failed = static function (OldPicture $picture, string $why) use ($report): void {
            $report->note('Pictures that could not be fetched', $picture->name . ': ' . $why);
        };

        /** @var SplObjectStorage<object, OldPicture> $asked */
        $asked = new SplObjectStorage();
        foreach ($pictures as $picture) {
            if ($website !== null && preg_match('#^/[^/\\\\]#', $picture->address) !== 1) {
                $failed($picture, 'not an address of the old website');
                continue;
            }
            if ($website === null && preg_match('#^https?://#i', $picture->address) !== 1) {
                $failed($picture, 'not a web address');
                continue;
            }
            try {
                $asked[$client->request('GET', $website . $picture->address, [
                    'buffer' => false,
                    'timeout' => 5,
                    'max_duration' => 15,
                    // The operator named the old website, so nothing there may lead to another one.
                    'max_redirects' => $website === null ? 3 : 0,
                ])] = $picture;
            } catch (TransportExceptionInterface | InvalidArgumentException) {
                $failed($picture, 'the address does not answer');
            }
        }

        /** @var array<int, string> $bodies */
        $bodies = [];
        $responses = iterator_to_array($asked, false);
        foreach ($client->stream($responses) as $response => $chunk) {
            $picture = $asked[$response];
            $key = spl_object_id($response);
            try {
                if ($chunk->isFirst() && $response->getStatusCode() !== 200) {
                    $failed($picture, 'the answer was ' . $response->getStatusCode());
                    $response->cancel();
                    continue;
                }
                $bodies[$key] = ($bodies[$key] ?? '') . $chunk->getContent();
                if (strlen($bodies[$key]) > self::MAX_BYTES) {
                    unset($bodies[$key]);
                    $failed($picture, 'larger than 2 MB');
                    $response->cancel();
                    continue;
                }
                if (!$chunk->isLast()) {
                    continue;
                }
            } catch (TransportExceptionInterface) {
                unset($bodies[$key]);
                $failed($picture, 'the address does not answer');
                $response->cancel();
                continue;
            }

            // What it is, not what its name or the old web server says.
            $ending = self::ENDINGS[new finfo(FILEINFO_MIME_TYPE)->buffer($bodies[$key])] ?? null;
            if ($ending === null) {
                $failed($picture, 'not a JPEG, PNG, or WebP picture');
            } else {
                $file = sprintf('%s-%d-%s.%s', $picture->class === UserEntity::class ? 'player' : 'team', $picture->id, bin2hex(random_bytes(6)), $ending);
                $this->avatarStorage->write($file, $bodies[$key]);
                $fetched[$file] = $picture;
            }
            unset($bodies[$key]);
        }

        return $fetched;
    }
}
