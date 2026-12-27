<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\MapListEntryViewData;
use App\Entity\MapAliasEntity;
use App\Enum\PermissionEnum;
use App\Form\Type\MapCountAsType;
use App\Service\MapService;
use App\Service\NameFolding;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsCsrfTokenValid;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Those who correct matches let two names of one map count as one
 * (docs/domain/matches.md). Not at /maps: a league may want a page of its own there.
 */
#[IsGranted(PermissionEnum::MATCH_EDIT->value)]
final class MapController extends AbstractController
{
    public function __construct(private readonly MapService $mapService)
    {
    }

    #[Route('/matches/maps', name: 'app_map_list', methods: ['GET'])]
    public function list(): Response
    {
        $maps = $this->mapService->list();

        return $this->render('pages/map/list.html.twig', [
            'maps' => $maps,
            // A map alone has none to count as.
            'canCountAs' => count(self::ownMaps($maps)) > 1,
        ]);
    }

    #[Route('/matches/maps/count-as', name: 'app_map_count_as', methods: ['GET', 'POST'])]
    public function countAs(Request $request, #[MapQueryParameter] string $map = ''): Response
    {
        $maps = $this->mapService->list();
        $entry = array_find($maps, static fn(MapListEntryViewData $entry): bool => NameFolding::fold($entry->name) === NameFolding::fold($map))
            ?? throw $this->createNotFoundException(sprintf('No match was played on "%s".', $map));
        $others = array_values(array_filter(self::ownMaps($maps), static fn(string $name): bool => $name !== $entry->name));
        // Somebody else was faster: the list says how it stands.
        if ($entry->ruleId !== null || $others === []) {
            return $this->redirectToRoute('app_map_list');
        }

        $form = $this->createForm(MapCountAsType::class, options: ['entry' => $entry, 'maps' => $others]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $name = $form->get('map')->getData();
            if ($this->mapService->countAs($entry->name, $name)) {
                $this->addFlash('maps', ['done' => 'counts_as', 'map' => $entry->name, 'as' => $name]);
            }

            return $this->redirectToRoute('app_map_list');
        }

        return $this->render('pages/map/count_as.html.twig', ['form' => $form, 'entry' => $entry]);
    }

    #[Route('/matches/maps/{id}/count-separately', name: 'app_map_count_separately', methods: ['POST'])]
    // The stateless token id that every form uses (config/packages/csrf.yaml).
    #[IsCsrfTokenValid('submit')]
    public function countSeparately(MapAliasEntity $rule): Response
    {
        $this->mapService->countSeparately($rule);
        $this->addFlash('maps', ['done' => 'counts_separately', 'map' => $rule->alias, 'as' => $rule->name]);

        return $this->redirectToRoute('app_map_list');
    }

    /**
     * @param list<MapListEntryViewData> $maps
     *
     * @return list<string> the names that do not count as another map
     */
    private static function ownMaps(array $maps): array
    {
        return array_values(array_map(
            static fn(MapListEntryViewData $entry): string => $entry->name,
            array_filter($maps, static fn(MapListEntryViewData $entry): bool => $entry->ruleId === null),
        ));
    }
}
