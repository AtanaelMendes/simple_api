<?php

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\ValidationException;
use App\Utils\Logger;
use App\Services\UserService;

class UserController extends Controller
{
    private $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new UserService();
    }

    /**
     * List all users
     * GET /users
     */
    public function index(Request $request, Response $response)
    {
        try {
            $users = $this->service->getAll();
            return $response->success($users, 'Users retrieved successfully');
        } catch (\Exception $e) {
            Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            Logger::warning($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            Logger::info($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            return $response->error('Error retrieving users: ' . $e->getMessage());
        }
    }

    /**
     * Get user by ID
     * GET /users/{id}
     */
    public function show(Request $request, Response $response)
    {
        try {
            $id = $request->getRouteParam('id');

            if (empty($id)) {
                return $response->validationError('User ID is required');
            }

            $user = $this->service->getById($id);

            if (!$user) {
                return $response->notFound('User not found');
            }

            return $response->success($user, 'User retrieved successfully');
        } catch (\Exception $e) {
            Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            return $response->error('Error retrieving user: ' . $e->getMessage());
        }
    }

    /**
     * Create a new user
     * POST /users
     */
    public function store(Request $request, Response $response)
    {
        try {
            [$data, $errors] = $this->validateUserInput($request, true);
            if ($errors !== []) {
                return $response->validationError($errors);
            }

            $user = $this->service->create($data);

            return $response->created($user, 'User created successfully');
        } catch (\Exception $e) {
            if (strpos($e->getMessage(), 'already exists') !== false) {
                return $response->validationError($e->getMessage());
            }
            Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            return $response->error('Error creating user: ' . $e->getMessage());
        }
    }

    /**
     * Update an existing user
     * PUT /users/{id}
     */
    public function update(Request $request, Response $response)
    {
        try {
            $id = $request->getRouteParam('id');

            if (empty($id)) {
                return $response->validationError('User ID is required');
            }

            if ($request->getParams() === []) {
                return $response->validationError('No data provided for update');
            }

            [$data, $errors] = $this->validateUserInput($request, false);
            if ($errors !== []) {
                return $response->validationError(reset($errors));
            }

            $user = $this->service->update($id, $data);

            if (!$user) {
                return $response->notFound('User not found');
            }

            return $response->success($user, 'User updated successfully');
        } catch (\Exception $e) {
            Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            return $response->error('Error updating user: ' . $e->getMessage());
        }
    }

    /**
     * Collect field errors and pass only validated values to the service.
     * Creation requires all three fields. An update processes supplied values.
     *
     * @return array{0: array<string, string>, 1: array<string, string>}
     */
    private function validateUserInput(Request $request, bool $creating): array
    {
        $nameError = 'Name must be between 1 and 100 characters';
        $emailError = 'Invalid email format';
        $passwordError = 'Password must be at least 6 characters';

        $fields = [
            'user_email' => fn () => $request->getEmailVal('user_email')
                ->invalidType($emailError)
                ->strMaxLength(150, $emailError)
                ->required($emailError),
            'user_name' => fn () => $request->getStringVal('user_name')
                ->invalidType($nameError)
                ->strMinLength(1, $nameError)
                ->strMaxLength(100, $nameError)
                ->required($nameError),
            'user_password' => function () use ($request, $passwordError): string {
                $password = $request->getRawStringVal('user_password')
                    ->invalidType($passwordError)
                    ->strMinLength(6, $passwordError)
                    ->required($passwordError);

                if (str_contains($password, "\0")) {
                    throw new ValidationException('user_password', 'Password contains a null character');
                }

                return $password;
            },
        ];

        $data = [];
        $errors = [];
        $params = $request->getParams();
        foreach ($fields as $field => $validate) {
            if (!$creating && !isset($params[$field])) {
                continue;
            }

            try {
                $data[$field] = $validate();
            } catch (ValidationException $error) {
                $errors[$error->getField()] = $error->getMessage();
            }
        }

        return [$data, $errors];
    }

    /**
     * Soft delete a user
     * DELETE /users/{id}
     */
    public function destroy(Request $request, Response $response)
    {
        try {
            $id = $request->getRouteParam('id');

            if (empty($id)) {
                return $response->validationError('User ID is required');
            }

            $deleted = $this->service->delete($id);

            if (!$deleted) {
                return $response->notFound('User not found');
            }

            return $response->success(null, 'User deleted successfully');
        } catch (\Exception $e) {
            Logger::error($e->getMessage(), basename(__FILE__)." linha-> ".__LINE__, "UserController_");
            return $response->error('Error deleting user: ' . $e->getMessage());
        }
    }
}
