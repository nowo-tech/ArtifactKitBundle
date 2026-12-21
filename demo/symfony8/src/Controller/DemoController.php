<?php

declare(strict_types=1);

namespace App\Controller;

use App\Artifact\Teams;
use App\Form\LoginType;
use LogicException;
use Nowo\UiKitBundle\View\AuthPage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

use function in_array;
use function is_string;
use function preg_match;

/**
 * Demo pages: the home page (the two teams and your role in each) and the form login. Everything else (lists, viewer,
 * publish, rename, trash, administrators' list and the content route) is the kit's.
 */
final class DemoController extends AbstractController
{
    #[Route('/', name: 'demo_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $user   = $this->getUser();
        $person = $user instanceof UserInterface ? $user->getUserIdentifier() : null;
        $teams  = [];
        foreach (Teams::TEAMS as $key => $title) {
            $teams[] = ['key' => $key, 'title' => $title, 'role' => $person === null ? null : Teams::role($key, $person)];
        }

        return $this->render('demo/home.html.twig', [
            'teams'  => $teams,
            'person' => $person,
            'admin'  => $person !== null && in_array($person, Teams::INSTANCE_ADMINS, true),
            'worker' => $request->server->has('FRANKENPHP_WORKER'),
        ]);
    }

    #[Route('/login', name: 'demo_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $auth): Response
    {
        // Back to the page that asked for a sign-in; same-origin paths only.
        $target = $request->query->get('_target_path');
        $form   = $this->createForm(LoginType::class, null, [
            'action'        => $this->generateUrl('demo_login'),
            'last_username' => $auth->getLastUsername(),
            'target_path'   => is_string($target) && preg_match('#\A/(?![/\\\\])[^\\s]*\z#', $target) === 1 ? $target : $this->generateUrl('demo_home'),
        ]);
        $error = $auth->getLastAuthenticationError();

        return $this->render('@NowoUiKit/page/auth.html.twig', ['page' => new AuthPage(
            'Sign in',
            $form->createView(),
            'Demo users: alice (manager, Team A), bob (editor, Team A; viewer, Team B), carol (viewer, Team A), dave (manager, Team B) and root (administrator). Run "make users" for the password.',
            'Artifact Kit demo',
            $error !== null ? 'The username or password is incorrect.' : null,
            'Sign in',
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'login-form'],
            documentTitle: 'Sign in',
        )], new Response(status: $error !== null ? 401 : 200));
    }

    #[Route('/logout', name: 'demo_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new LogicException('Handled by the firewall.');
    }
}
