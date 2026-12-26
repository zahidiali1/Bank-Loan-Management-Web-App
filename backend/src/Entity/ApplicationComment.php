<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\ApplicationCommentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ApplicationCommentRepository::class)]
#[ORM\Table(name: 'application_comment')]
#[ORM\Index(name: 'idx_application_comment_application_created', columns: ['application_id', 'created_at'])]
class ApplicationComment
{
    public const TYPE_COMMENT = 'COMMENT';
    public const TYPE_RECOMMENDATION = 'RECOMMENDATION';
    public const TYPE_DECISION = 'DECISION';

    public const TYPES = [
        self::TYPE_COMMENT,
        self::TYPE_RECOMMENDATION,
        self::TYPE_DECISION,
    ];

    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(inversedBy: 'comments')]
    #[ORM\JoinColumn(name: 'application_id', nullable: false)]
    private ?LoanApplication $application = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(name: 'author_id', nullable: false)]
    private ?AppUser $author = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank]
    private string $body = '';

    #[ORM\Column(length: 30, options: ['default' => self::TYPE_COMMENT])]
    #[Assert\Choice(choices: self::TYPES)]
    private string $type = self::TYPE_COMMENT;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct()
    {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }
    public function getApplication(): ?LoanApplication
    {
        return $this->application;
    }
    public function setApplication(?LoanApplication $application): self
    {
        $this->application = $application;
        return $this;
    }
    public function getAuthor(): ?AppUser
    {
        return $this->author;
    }
    public function setAuthor(?AppUser $author): self
    {
        $this->author = $author;
        return $this;
    }
    public function getBody(): string
    {
        return $this->body;
    }
    public function setBody(string $body): self
    {
        $this->body = trim($body);
        return $this;
    }
    public function getType(): string
    {
        return $this->type;
    }
    public function setType(string $type): self
    {
        $this->type = $type;
        return $this;
    }
    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
