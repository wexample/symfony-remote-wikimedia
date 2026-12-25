<?php

namespace Wexample\SymfonyRemoteWikimedia\Service;

use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Wexample\PhpApi\Common\ClientOptions;
use Wexample\PhpRemote\Class\RemoteStatus;
use Wexample\PhpRemote\Exception\RemoteException;
use Wexample\SymfonyRemote\Class\AbstractHttpRemote;
use Wexample\SymfonyRemoteWikimedia\Class\CommonsFile;

/**
 * Wikimedia Commons, through its API: what files are — fifty a request, the most
 * it answers at once — and their download.
 *
 * Wikimedia turns away clients that do not say who they are: every request carries
 * the configured user agent. A request failing is tried again as the options say —
 * after the delay Wikimedia asks for when it limits the rate (`Retry-After`) —,
 * then raised as a RemoteException.
 */
class CommonsClient extends AbstractHttpRemote
{
    public const string KEY = 'wikimedia_commons';

    public const string DEFAULT_API_URL = 'https://commons.wikimedia.org/w/api.php';

    /** The most titles the API reads in one request. */
    private const int BATCH = 50;

    public function __construct(
        HttpClientInterface $httpClient,
        string $userAgent,
        private readonly string $apiUrl = self::DEFAULT_API_URL,
        ClientOptions $options = new ClientOptions(timeout: 60, retries: 2, retryDelay: 5),
    ) {
        parent::__construct($httpClient, $options, ['User-Agent' => $userAgent]);
    }

    public function getKey(): string
    {
        return self::KEY;
    }

    public function getLabel(): string
    {
        return 'Wikimedia Commons';
    }

    protected function probe(): RemoteStatus
    {
        $this->query(['action' => 'query', 'meta' => 'siteinfo']);

        return RemoteStatus::up();
    }

    /**
     * The file a Commons address names, as Wikidata gives one (`http://commons.wikimedia.org/wiki/Special:FilePath/Emmanuel%20Macron.jpg`).
     */
    public static function getFileName(string $url): string
    {
        return str_replace('_', ' ', rawurldecode(basename(parse_url($url, PHP_URL_PATH) ?? $url)));
    }

    /**
     * @param list<string> $names the files, without the `File:` namespace
     * @param int          $width the thumbnail's width
     *
     * @return array<string, CommonsFile> by the name asked for; a file Commons does not have is left out
     */
    public function getFiles(
        array $names,
        int $width
    ): array {
        $files = [];

        foreach (array_chunk(array_values(array_unique($names)), self::BATCH) as $batch) {
            $answer = $this->query([
                'action' => 'query',
                'titles' => implode('|', array_map(static fn (string $name): string => 'File:'.$name, $batch)),
                'prop' => 'imageinfo',
                'iiprop' => 'url|size|mime|extmetadata',
                'iiurlwidth' => $width,
                'iiextmetadatafilter' => 'Artist|LicenseShortName|LicenseUrl',
            ]);

            // The API answers under its own spelling of a title — spaces for
            // underscores, a capital first —: the name asked for is found again through it.
            $asked = array_combine(array_map(static fn (string $name): string => 'File:'.$name, $batch), $batch);

            foreach ($answer['query']['normalized'] ?? [] as $normalized) {
                $asked[$normalized['to']] = $asked[$normalized['from']] ?? $normalized['to'];
            }

            foreach ($answer['query']['pages'] ?? [] as $page) {
                $info = $page['imageinfo'][0] ?? null;

                if (null === $info || isset($page['missing'])) {
                    continue;
                }

                $name = $asked[$page['title']] ?? substr($page['title'], strlen('File:'));
                $files[$name] = $this->readFile(substr($page['title'], strlen('File:')), $info);
            }
        }

        return $files;
    }

    /**
     * Streamed to $path, as any remote downloads: written aside, then moved in place.
     */
    public function download(
        string $url,
        string $path,
        array $options = []
    ): void {
        parent::download($url, $path, $options);
    }

    /**
     * @param array<string, mixed> $info
     */
    private function readFile(
        string $name,
        array $info
    ): CommonsFile {
        $metadata = $info['extmetadata'] ?? [];
        $text = static fn (string $key): ?string => '' !== ($value = trim(html_entity_decode(strip_tags((string) ($metadata[$key]['value'] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')))
            ? preg_replace('/\s+/u', ' ', $value)
            : null;

        // A drawing's thumbnail is its rendering, whatever its width: the
        // drawing itself is no picture a library can make smaller.
        $rendered = 'image/svg+xml' === ($info['mime'] ?? null);

        // Text anyone may write on the file's page, which a credit prints as a link: kept only when it is the
        // address of a page, not a `javascript:` one the link would run.
        $licenseUrl = $text('LicenseUrl');

        return new CommonsFile(
            $name,
            $this->withoutTracking($info['url']),
            isset($info['thumburl']) && ($rendered || ($info['thumbwidth'] ?? 0) < ($info['width'] ?? 0)) ? $this->withoutTracking($info['thumburl']) : null,
            (int) ($info['width'] ?? 0),
            (int) ($info['height'] ?? 0),
            (string) ($info['mime'] ?? 'application/octet-stream'),
            $info['descriptionurl'],
            $text('Artist'),
            $text('LicenseShortName'),
            null !== $licenseUrl && 1 === preg_match('#^(https?:)?//#i', $licenseUrl) ? $licenseUrl : null,
        );
    }

    /**
     * The addresses come with `utm_*` parameters, for Wikimedia's statistics: nothing a download needs.
     */
    private function withoutTracking(string $url): string
    {
        return preg_replace('/\?utm_[^#]*$/', '', $url);
    }

    /**
     * @param array<string, scalar> $query
     *
     * @return array<string, mixed>
     */
    private function query(array $query): array
    {
        return $this->request('GET', $this->apiUrl, [
            'query' => $query + ['format' => 'json', 'formatversion' => 2],
        ], static function (ResponseInterface $response): array {
            $answer = $response->toArray();

            // Under HTTP 200: a limited rate, a lagging replica, as well as a question it does not read.
            if (isset($answer['error'])) {
                throw new RemoteException(self::KEY, sprintf('Commons answered an error: %s', $answer['error']['info'] ?? $answer['error']['code'] ?? 'unknown'));
            }

            return $answer;
        });
    }
}
