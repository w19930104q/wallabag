<?php

namespace Wallabag\Entity;

use Doctrine\ORM\Mapping as ORM;
use Wallabag\Helper\EntityTimestampsTrait;
use Wallabag\Repository\ImportMessageTrackerRepository;

#[ORM\Table(name: '`import_message_tracker`')]
#[ORM\Index(columns: ['user_id', 'hashed_url'])]
#[ORM\Index(columns: ['user_id', 'status'])]
#[ORM\Entity(repositoryClass: ImportMessageTrackerRepository::class)]
#[ORM\HasLifecycleCallbacks]
class ImportMessageTracker
{
    use EntityTimestampsTrait;

    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_ERROR = 'error';

    #[ORM\Column(name: 'id', type: 'integer')]
    #[ORM\Id]
    #[ORM\GeneratedValue(strategy: 'AUTO')]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    private ?User $user = null;

    #[ORM\Column(name: 'hashed_url', type: 'string', length: 40)]
    private string $hashedUrl = '';

    #[ORM\Column(name: 'url', type: 'text', nullable: true)]
    private ?string $url = null;

    #[ORM\Column(name: 'status', type: 'string', length: 20, options: ['default' => 'pending'])]
    private string $status = self::STATUS_PENDING;

    #[ORM\Column(name: 'attempts', type: 'integer', options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(name: 'message', type: 'text', nullable: true)]
    private ?string $message = null;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    private ?\DateTimeInterface $createdAt = null;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private ?\DateTimeInterface $updatedAt = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getHashedUrl(): string
    {
        return $this->hashedUrl;
    }

    public function setHashedUrl(string $hashedUrl): self
    {
        $this->hashedUrl = $hashedUrl;

        return $this;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function setUrl(?string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function setAttempts(int $attempts): self
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function incrementAttempts(): self
    {
        ++$this->attempts;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function isTerminal(): bool
    {
        return \in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_SKIPPED], true);
    }
}
