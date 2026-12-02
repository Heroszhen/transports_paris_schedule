<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Station;
use App\Repository\StationRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PrimService
{
    public const MONITORING_PREFIX = 'STIF:StopPoint:Q:';
    public const STOP_MONITORING_URL = 'stop-monitoring';

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly StationRepository $stationRepository,
    ) {
    }

    public function getStationScheldules(int $stationId): array
    {
        $scheldules = [];

        $getScheldule = function (HttpClientInterface $httpClient, Station $station) use (&$scheldules) {
            // $tab = explode(':', $station->getStopId() ?? '');
            // $code = end($tab);
            // $monitoringRef = self::MONITORING_PREFIX.$code.':';
            $stopId = $station->getStopId() ?? '';
            $tab = explode(':', $stopId);
            $code = end($tab);
            $prefix = str_contains($stopId, 'monomodalStopPlace') ? 'STIF:StopArea:SP:' : self::MONITORING_PREFIX;
            $monitoringRef = $prefix.$code.':';
            $query = ['MonitoringRef' => $monitoringRef];

            try {
                $response = $httpClient->request('GET', $_ENV['PRIM_API_ENDPOINT'].self::STOP_MONITORING_URL, [
                    'query' => $query,
                    'headers' => [
                        'apikey' => $_ENV['PRIM_API_TOKEN'],
                    ],
                ]);

                if (Response::HTTP_OK === $response->getStatusCode()) {
                    $data = $response->toArray();
                    $visits = $data['Siri']['ServiceDelivery']['StopMonitoringDelivery'][0]['MonitoredStopVisit'] ?? [];

                    foreach ($visits as $visit) {
                        $journey = $visit['MonitoredVehicleJourney'];
                        $call = $journey['MonitoredCall'];
                        $destination = $journey['DestinationName'][0]['value'];
                        $expectedTime = isset($call['ExpectedArrivalTime']) ? $call['ExpectedArrivalTime'] : $call['ExpectedDepartureTime'];

                        $date = (new \DateTime($expectedTime))->setTimezone(new \DateTimeZone('Europe/Paris'));
                        if ($date->getTimestamp() < time() - 60) {
                            continue;
                        }

                        $scheldules[$destination][] = [
                            'time' => $date->format('H:i'),
                            'timestamp' => $date->getTimestamp(),
                            'status' => $call['DepartureStatus'],
                            'isRealTime' => true,
                        ];
                    }
                }
            } catch (\Exception $exception) {
            }
        };

        $station = $this->stationRepository->findOneBy(['id' => $stationId]);
        if (!$station instanceof Station) {
            throw new NotFoundHttpException('station_not_found');
        }
        $getScheldule($this->httpClient, $station);

        $otherStations = $this->stationRepository->getAnotherStations($station);
        foreach ($otherStations as $otherStation) {
            $getScheldule($this->httpClient, $otherStation);
        }

        foreach ($scheldules as $destination => $times) {
            usort($times, fn (array $a, array $b) => $a['timestamp'] <=> $b['timestamp']);
            $scheldules[$destination] = $times;
        }

        return $scheldules;
    }
}
