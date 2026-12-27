<?php

namespace App\Service;

use App\Guard\MessageGuard;
use App\Models\Message;
use App\Models\User;
use App\Repository\MessageRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MessageService
{
    public function __construct(private MessageRepository $messageRepository, private FileService $fileService) {}

    /** @param  string  $box  "inbox" or "sent" */
    public function listMessage(User $user, string $box, ?string $search): LengthAwarePaginator
    {
        $isInbox = $box === 'inbox';
        $like = '%'.addcslashes((string) $search, '%_\\').'%';

        return Message::with(['sender', 'recipient', 'files'])
            ->when($isInbox, fn ($query) => $query->inboxOf($user), fn ($query) => $query->sentBy($user))
            ->when($search, fn ($query) => $query->where(fn ($any) => $any
                ->whereLike('subject', $like)
                ->orWhereHas($isInbox ? 'sender' : 'recipient', fn ($person) => $person->search($search))))
            ->latest('id')->paginate(50);
    }

    public function unreadCount(User $user): int
    {
        return Message::inboxOf($user)->whereNull('read_at')->count();
    }

    /** Opening a message you received marks it as read. */
    public function open(Message $message, User $user): Message
    {
        if ($message->recipient_id === $user->id && ! $message->read_at) {
            $this->messageRepository->update($message, ['read_at' => now()]);
        }

        return $message->load(['sender', 'recipient', 'files']);
    }

    /** People you may write to. */
    public function contacts(User $user, ?string $search): Collection
    {
        return User::contactsOf($user)->search($search)
            ->orderBy('last_name')->orderBy('first_name')->limit(50)->get()
            ->filter(fn (User $person) => MessageGuard::allowsMessagesFrom($user, $person))->values();
    }

    /** @param  array<UploadedFile>  $uploads */
    public function send(User $sender, array $data, array $uploads = []): Message
    {
        $recipient = User::firstWhere('uuid', $data['recipient_uuid']);

        if (! $recipient || ! MessageGuard::canWriteTo($sender, $recipient)) {
            throw ValidationException::withMessages(['recipient_uuid' => "You can't send messages to this person."]);
        }

        return DB::transaction(function () use ($sender, $recipient, $data, $uploads) {
            $message = $this->messageRepository->create([
                'sender_id' => $sender->id,
                'recipient_id' => $recipient->id,
                'subject' => $data['subject'],
                'body' => $data['body'] ?? '',
            ]);
            $this->messageRepository->attachFiles($message, collect($uploads)->map(fn (UploadedFile $upload) => $this->fileService->store($upload, $sender)));

            return $message->load(['sender', 'recipient', 'files']);
        });
    }

    public function setRead(User $user, array $uuids, bool $read): void
    {
        $this->messageRepository->setRead($user, $uuids, $read);
    }

    public function remove(User $user, array $uuids): void
    {
        $this->messageRepository->removeFor($user, $uuids);
    }
}
