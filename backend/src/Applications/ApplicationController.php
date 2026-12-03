<?php

declare(strict_types=1);

namespace App\Applications;

use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class ApplicationController
{
    private const MAX_PER_PAGE = 50;

    public function __construct(
        private readonly ApplicationRepository $applications,
        private readonly \Closure $today,
    ) {
    }

    /** @return array<string, string> */
    private static function rules(): array
    {
        return [
            'company' => 'required|string|max:150',
            'position' => 'required|string|max:150',
            'status' => 'nullable|string|' . Status::rule(),
            'location' => 'nullable|string|max:150',
            'job_url' => 'nullable|string|url|max:500',
            'applied_on' => 'nullable|string|date',
            'deadline' => 'nullable|string|date',
            'notes' => 'nullable|string|max:5000',
        ];
    }

    /** GET /api/applications?status=&q=&sort=&page=&per_page= */
    public function index(Request $request): Response
    {
        $filters = Validator::validate([
            'status' => $request->query('status'),
            'q' => $request->query('q'),
            'sort' => $request->query('sort'),
        ], [
            'status' => 'nullable|string|' . Status::rule(),
            'q' => 'nullable|string|max:100',
            'sort' => 'nullable|string|in:newest,oldest,deadline,company',
        ]);

        $page = max(1, (int) $request->query('page', 1));
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', 10)));

        $result = $this->applications->paginate($this->userId($request), $filters, $page, $perPage);

        return Response::json([
            'data' => $result['items'],
            'meta' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $result['total'],
                'last_page' => max(1, (int) ceil($result['total'] / $perPage)),
            ],
        ]);
    }

    public function show(Request $request): Response
    {
        return Response::json(['data' => $this->findOrFail($request)]);
    }

    public function store(Request $request): Response
    {
        $data = Validator::validate($request->body(), self::rules());
        $this->checkDates($data);

        $id = $this->applications->create($this->userId($request), $data);
        return Response::json(['data' => $this->applications->find($this->userId($request), $id)], 201);
    }

    /** PATCH: only the fields sent are validated and changed. */
    public function update(Request $request): Response
    {
        $current = $this->findOrFail($request);
        $data = Validator::validate($request->body(), self::rules(), partial: true);
        if (array_key_exists('company', $data) && $data['company'] === null
            || array_key_exists('position', $data) && $data['position'] === null) {
            throw HttpException::validation(['company' => 'Company and position cannot be empty.']);
        }
        if (array_key_exists('status', $data) && $data['status'] === null) {
            unset($data['status']);
        }
        $this->checkDates($data + $current);

        $this->applications->update($current, $data);
        return Response::json(['data' => $this->applications->find($this->userId($request), (int) $current['id'])]);
    }

    public function destroy(Request $request): Response
    {
        if (!$this->applications->delete($this->userId($request), (int) $request->attribute('id'))) {
            throw HttpException::notFound('Application not found.');
        }
        return Response::noContent();
    }

    public function history(Request $request): Response
    {
        $application = $this->findOrFail($request);
        return Response::json(['data' => $this->applications->history((int) $application['id'])]);
    }

    public function stats(Request $request): Response
    {
        return Response::json(['data' => $this->applications->stats($this->userId($request), ($this->today)())]);
    }

    /** @return array<string, mixed> */
    private function findOrFail(Request $request): array
    {
        $application = $this->applications->find($this->userId($request), (int) $request->attribute('id'));
        if ($application === null) {
            throw HttpException::notFound('Application not found.');
        }
        return $application;
    }

    /** @param array<string, mixed> $data */
    private function checkDates(array $data): void
    {
        $applied = $data['applied_on'] ?? null;
        $deadline = $data['deadline'] ?? null;
        if ($applied !== null && $deadline !== null && $applied > $deadline) {
            throw HttpException::validation(['applied_on' => 'The applied date cannot be after the deadline.']);
        }
    }

    private function userId(Request $request): int
    {
        return (int) $request->attribute('userId');
    }
}
