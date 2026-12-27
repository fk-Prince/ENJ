<?php

namespace App\Service;

use App\Models\User;
use App\Repository\UserRepository;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Makes the school Microsoft account of someone new, with the Microsoft Graph API.
 * Microsoft Entra has to allow it with the application permissions User.Create and User.Read.All.
 */
class MicrosoftAccountService
{
    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    private const MOST_TRIES = 20;

    /** The clock of Microsoft can differ a little from ours. */
    private const CLOCK_MINUTES = 5;

    /** Without what looks the same on paper, like l and I. */
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyz';

    public function __construct(private UserRepository $userRepository, private MicrosoftLoginService $microsoftLoginService, private SecurityLogService $securityLogService) {}

    /** Without a domain the registrar types the school email of an account that exists already. */
    public function isOn(): bool
    {
        return $this->microsoftLoginService->isSetUp() && filled(config('services.microsoft.domain'));
    }

    /**
     * Someone new gets a first password for the email they have. The account itself is made with make(), outside of any transaction:
     * Microsoft can be slow, and what it did can't be undone here.
     */
    public function prepare(User $student): void
    {
        $password = $this->letters(4, true).'-'.random_int(1000, 9999).'-'.$this->letters(4);
        $this->userRepository->awaitMicrosoft($student, $student->email, $password);
    }

    /**
     * From their name, like ana.lopez@ and then ana.lopez2@. Only looks at the accounts here, make() finds out about those in Microsoft.
     *
     * @return array{string, int} With the number in it.
     */
    public function freeEmail(string $firstName, string $lastName, int $number = 1): array
    {
        while (User::where('email', $email = $this->email($firstName, $lastName, $number))->exists()) {
            $number++;
        }

        return [$email, $number];
    }

    private function email(string $firstName, string $lastName, int $number): string
    {
        $clean = fn (string $name) => preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($name)));
        $name = rtrim(substr(trim($clean($firstName).'.'.$clean($lastName), '.'), 0, 50), '.') ?: 'student';

        return $name.($number > 1 ? $number : '').'@'.mb_strtolower(ltrim(trim(config('services.microsoft.domain')), '@'));
    }

    /**
     * Can be done again when it failed. When Microsoft made the account but its answer got lost, that account is used.
     *
     * @return array{email: string, password: string} The password is forgotten here once the account is made.
     */
    public function make(User $student): array
    {
        $password = $student->student->microsoft_password;
        $graph = $this->graph();
        $number = 1;

        for ($try = 0; $try < self::MOST_TRIES; $try++) {
            $response = $graph->post('/users', $this->account($student, $password));
            $id = $this->isTaken($response) ? $this->madeBefore($graph, $student) : $response->throw()->json('id');
            if ($id) {
                $this->userRepository->finishMicrosoft($student, $id);
                $this->securityLogService->record('Microsoft account made', $student);

                return ['email' => $student->email, 'password' => $password];
            }
            throw_unless($this->isTaken($response), RuntimeException::class, 'Microsoft did not send the id of the new account.');

            [$email, $number] = $this->freeEmail($student->first_name, $student->last_name, $number + 1);
            $this->userRepository->awaitMicrosoft($student, $email, $password);
        }

        throw new RuntimeException('Every email that was tried is taken in Microsoft.');
    }

    private function account(User $student, string $password): array
    {
        return [
            'accountEnabled' => true,
            'displayName' => mb_substr($student->name, 0, 256),
            'givenName' => mb_substr($student->first_name, 0, 64),
            'surname' => mb_substr($student->last_name, 0, 64),
            'userPrincipalName' => $student->email,
            'mailNickname' => Str::before($student->email, '@'),
            // At most 16 characters.
            'employeeId' => $student->student->student_number,
            // Microsoft needs a country before it can give a license.
            'usageLocation' => 'PH',
            'passwordProfile' => ['forceChangePasswordNextSignIn' => true, 'password' => $password],
        ];
    }

    private function isTaken(Response $response): bool
    {
        return in_array($response->status(), [400, 409], true) && str_contains((string) $response->json('error.message'), 'already exists');
    }

    /** The account with this email, if it was made for this student: with their number, and not before they were added here. */
    private function madeBefore(PendingRequest $graph, User $student): ?string
    {
        $response = $graph->get('/users/'.rawurlencode($student->email), ['$select' => 'id,employeeId,createdDateTime']);
        // Not allowed to look: then it counts as the account of someone else.
        if (in_array($response->status(), [403, 404], true)) {
            return null;
        }
        $found = $response->throw()->json();
        $isTheirs = ($found['employeeId'] ?? null) === $student->student->student_number
            && CarbonImmutable::parse($found['createdDateTime'] ?? '2000-01-01')->gte($student->created_at->subMinutes(self::CLOCK_MINUTES));

        return $isTheirs ? $found['id'] : null;
    }

    /** As the eLMS itself, not as the person who is logged in. */
    private function graph(): PendingRequest
    {
        $token = Http::asForm()->connectTimeout(5)->timeout(8)->post('https://login.microsoftonline.com/'.config('services.microsoft.tenant').'/oauth2/v2.0/token', [
            'client_id' => config('services.microsoft.client_id'),
            'client_secret' => config('services.microsoft.client_secret'),
            'grant_type' => 'client_credentials',
            'scope' => 'https://graph.microsoft.com/.default',
        ])->throw()->json('access_token');

        return Http::baseUrl(self::GRAPH)->withToken($token)->connectTimeout(5)->timeout(8);
    }

    private function letters(int $count, bool $startsBig = false): string
    {
        $letters = implode('', array_map(fn () => self::LETTERS[random_int(0, strlen(self::LETTERS) - 1)], range(1, $count)));

        return $startsBig ? ucfirst($letters) : $letters;
    }
}
