<?php

declare(strict_types=1);

namespace App\Service\Loan;

use App\Entity\ApplicationComment;
use App\Entity\AppUser;
use App\Entity\Collateral;
use App\Entity\Customer;
use App\Entity\LoanApplication;
use App\Entity\LoanOffer;
use App\Repository\LoanApplicationRepository;
use App\Service\Loan\Exception\WorkflowException;
use App\Service\Notification\NotificationService;
use Doctrine\ORM\EntityManagerInterface;

/**
 * State machine and persistence for loan applications.
 *
 * DRAFT -> SUBMITTED -> UNDER_REVIEW -> APPROVED | REJECTED
 * (SUBMITTED -> REJECTED is also allowed; approval/rejection are terminal in Phase 5).
 */
final class LoanApplicationWorkflow
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LoanApplicationRepository $applications,
        private readonly NotificationService $notifications,
    ) {
    }

    public function createDraft(
        Customer $customer,
        LoanOffer $offer,
        AppUser $actor,
        string $amount,
        int $termMonths,
        string $purpose,
        string $currency = 'MAD',
    ): LoanApplication {
        $application = new LoanApplication();
        $application->setReference($this->applications->nextReference(new \DateTimeImmutable()));
        $application->setCustomer($customer);
        $application->setLoanOffer($offer);
        $application->setSubmittedBy($actor);
        $application->setRequestedAmount($amount);
        $application->setCurrency($currency);
        $application->setRequestedTermMonths($termMonths);
        $application->setPurpose($purpose);
        $application->refreshSnapshots();

        $this->em->persist($application);
        $this->em->flush();

        return $application;
    }

    public function updateDraft(
        LoanApplication $application,
        LoanOffer $offer,
        string $amount,
        int $termMonths,
        string $purpose,
        ?string $currency = null,
    ): void {
        $this->assertStatus($application, [LoanApplication::STATUS_DRAFT], 'Only draft applications can be modified.');

        $application->setLoanOffer($offer);
        $application->setRequestedAmount($amount);
        if ($currency !== null) {
            $application->setCurrency($currency);
        }
        $application->setRequestedTermMonths($termMonths);
        $application->setPurpose($purpose);
        $application->refreshSnapshots();

        $this->em->flush();
    }

    public function deleteDraft(LoanApplication $application): void
    {
        $this->assertStatus($application, [LoanApplication::STATUS_DRAFT], 'Only draft applications can be deleted.');

        $this->em->remove($application);
        $this->em->flush();
    }

    public function submit(LoanApplication $application): void
    {
        $this->assertStatus($application, [LoanApplication::STATUS_DRAFT], 'Only draft applications can be submitted.');

        $customer = $application->getCustomer();
        if (!$customer instanceof Customer || $customer->getStatus() !== Customer::STATUS_ACTIVE) {
            throw new WorkflowException('The customer record must be active to submit an application.');
        }

        $offer = $application->getLoanOffer();
        if (!$offer instanceof LoanOffer || !$offer->isActive()) {
            throw new WorkflowException('The loan offer must be active to submit an application.');
        }

        if (bccomp($application->getRequestedAmount(), $offer->getMinAmount(), 2) < 0
            || bccomp($application->getRequestedAmount(), $offer->getMaxAmount(), 2) > 0) {
            throw new WorkflowException('The requested amount is outside the range for this loan offer.');
        }
        if ($application->getRequestedTermMonths() < $offer->getMinTermMonths()
            || $application->getRequestedTermMonths() > $offer->getMaxTermMonths()) {
            throw new WorkflowException('The requested term is outside the range for this loan offer.');
        }

        $application->refreshSnapshots();
        $application->setStatus(LoanApplication::STATUS_SUBMITTED);
        $application->setSubmittedAt(new \DateTimeImmutable());
        $this->notifications->applicationSubmitted($application);

        $this->em->flush();
    }

    public function startReview(LoanApplication $application, AppUser $actor): void
    {
        $this->assertStatus(
            $application,
            [LoanApplication::STATUS_SUBMITTED],
            'Only submitted applications can be taken under review.',
        );

        $now = new \DateTimeImmutable();
        $application->setStatus(LoanApplication::STATUS_UNDER_REVIEW);
        $application->setReviewedBy($actor);
        $application->setReviewedAt($now);
        $this->notifications->applicationUnderReview($application, $actor);

        $this->em->flush();
    }

    public function recommend(
        LoanApplication $application,
        AppUser $actor,
        string $recommendation,
        ?int $score,
        ?string $note,
    ): void {
        $this->assertStatus(
            $application,
            [LoanApplication::STATUS_UNDER_REVIEW],
            'Recommendations can only be recorded while the application is under review.',
        );
        if (!in_array($recommendation, LoanApplication::RECOMMENDATIONS, true)) {
            throw new WorkflowException('Recommendation must be APPROVE or REJECT.');
        }
        if ($score !== null && ($score < 0 || $score > 100)) {
            throw new WorkflowException('Analyst score must be between 0 and 100.');
        }

        $now = new \DateTimeImmutable();
        $application->setAnalystRecommendation($recommendation);
        $application->setAnalystScore($score);
        $application->setReviewedBy($actor);
        $application->setReviewedAt($now);

        $note = $note !== null ? trim($note) : '';
        $body = $note !== ''
            ? $note
            : sprintf(
                'Recommended %s%s.',
                $recommendation,
                $score !== null ? ' with score '.$score : '',
            );
        $this->recordComment($application, $actor, $body, ApplicationComment::TYPE_RECOMMENDATION);

        $this->em->flush();
    }

    public function approve(LoanApplication $application, AppUser $actor, ?string $comment): void
    {
        $this->assertStatus(
            $application,
            [LoanApplication::STATUS_UNDER_REVIEW],
            'Only applications under review can be approved.',
        );

        $now = new \DateTimeImmutable();
        $comment = $comment !== null ? trim($comment) : '';
        $application->setStatus(LoanApplication::STATUS_APPROVED);
        $application->setDecidedBy($actor);
        $application->setDecidedAt($now);
        $application->setDecisionComment($comment !== '' ? $comment : null);

        $this->recordComment(
            $application,
            $actor,
            $comment !== '' ? $comment : 'Application approved.',
            ApplicationComment::TYPE_DECISION,
        );
        $this->notifications->applicationApproved($application, $actor);

        $this->em->flush();
    }

    public function reject(LoanApplication $application, AppUser $actor, string $reason): void
    {
        $this->assertStatus(
            $application,
            [LoanApplication::STATUS_SUBMITTED, LoanApplication::STATUS_UNDER_REVIEW],
            'Only submitted or under-review applications can be rejected.',
        );

        $reason = trim($reason);
        if ($reason === '') {
            throw new WorkflowException('A rejection reason is required.');
        }

        $application->setStatus(LoanApplication::STATUS_REJECTED);
        $application->setDecidedBy($actor);
        $application->setDecidedAt(new \DateTimeImmutable());
        $application->setDecisionComment($reason);

        $this->recordComment($application, $actor, $reason, ApplicationComment::TYPE_DECISION);
        $this->notifications->applicationRejected($application, $actor);

        $this->em->flush();
    }

    public function addComment(LoanApplication $application, AppUser $actor, string $body): ApplicationComment
    {
        $body = trim($body);
        if ($body === '') {
            throw new WorkflowException('Comment body is required.');
        }

        $comment = $this->recordComment($application, $actor, $body, ApplicationComment::TYPE_COMMENT);
        $this->em->flush();

        return $comment;
    }

    /**
     * @param array{type: string, description: string, estimatedValue: string, currency: string, status: string, pledgedAt: \DateTimeImmutable} $data
     */
    public function addCollateral(LoanApplication $application, array $data): Collateral
    {
        $this->assertCollateralEditable($application);

        $customer = $application->getCustomer();
        if (!$customer instanceof Customer) {
            throw new WorkflowException('The application has no customer.');
        }

        $collateral = new Collateral();
        $collateral->setCustomer($customer);
        $this->fillCollateral($collateral, $data);
        $application->addCollateral($collateral);

        $this->em->persist($collateral);
        $this->em->flush();

        return $collateral;
    }

    /**
     * @param array<string, mixed> $data any subset of type, description, estimatedValue, currency, status, pledgedAt
     */
    public function updateCollateral(Collateral $collateral, array $data): void
    {
        $application = $collateral->getApplication();
        if (!$application instanceof LoanApplication) {
            throw new WorkflowException('The collateral is not attached to an application.');
        }
        $this->assertCollateralEditable($application);

        $merged = [
            'type' => $data['type'] ?? $collateral->getType(),
            'description' => $data['description'] ?? $collateral->getDescription(),
            'estimatedValue' => $data['estimatedValue'] ?? $collateral->getEstimatedValue(),
            'currency' => $data['currency'] ?? $collateral->getCurrency(),
            'status' => $data['status'] ?? $collateral->getStatus(),
            'pledgedAt' => $data['pledgedAt'] ?? $collateral->getPledgedAt(),
        ];
        $this->fillCollateral($collateral, $merged);

        $this->em->flush();
    }

    public function removeCollateral(Collateral $collateral): void
    {
        $application = $collateral->getApplication();
        if (!$application instanceof LoanApplication) {
            throw new WorkflowException('The collateral is not attached to an application.');
        }
        $this->assertCollateralEditable($application);

        $application->removeCollateral($collateral);
        $this->em->remove($collateral);
        $this->em->flush();
    }

    /**
     * @param array{type: string, description: string, estimatedValue: string, currency: string, status: string, pledgedAt: \DateTimeImmutable} $data
     */
    private function fillCollateral(Collateral $collateral, array $data): void
    {
        $collateral->setType($data['type']);
        $collateral->setDescription($data['description']);
        $collateral->setEstimatedValue($data['estimatedValue']);
        $collateral->setCurrency($data['currency']);
        $collateral->setStatus($data['status']);
        $collateral->setPledgedAt($data['pledgedAt']);
        $collateral->setReleasedAt(
            $data['status'] === Collateral::STATUS_RELEASED ? new \DateTimeImmutable('today') : null,
        );
    }

    private function assertCollateralEditable(LoanApplication $application): void
    {
        if (!in_array($application->getStatus(), [
            LoanApplication::STATUS_DRAFT,
            LoanApplication::STATUS_SUBMITTED,
            LoanApplication::STATUS_UNDER_REVIEW,
        ], true)) {
            throw new WorkflowException('Collateral can only be changed before the application is decided.');
        }
    }

    /**
     * @param list<string> $allowed
     */
    private function assertStatus(LoanApplication $application, array $allowed, string $message): void
    {
        if (!in_array($application->getStatus(), $allowed, true)) {
            throw new WorkflowException($message);
        }
    }

    private function recordComment(
        LoanApplication $application,
        AppUser $actor,
        string $body,
        string $type,
    ): ApplicationComment {
        $comment = new ApplicationComment();
        $comment->setApplication($application);
        $comment->setAuthor($actor);
        $comment->setBody($body);
        $comment->setType($type);
        $application->addComment($comment);

        $this->em->persist($comment);

        return $comment;
    }
}
