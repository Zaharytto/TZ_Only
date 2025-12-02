<?php
if (!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED !== true) die();

use \Bitrix\Main\Loader;
use \Bitrix\Main\UserTable;
use \Bitrix\Main\Context;
use \Bitrix\Highloadblock\HighloadBlockTable as HLBT;

class LikeitFeedback extends \CBitrixComponent
{
    const IBLOCK_CARS_ID = 4;
    const IBLOCK_BOOKINGS_ID = 6;
    const HLBLOCK_POSITION_CATEGORY_ACCESS_ID = 4;
    private $dateFormat = 'd.m.Y H:i:s';
    private $dateExampleGetParam = '?date_start=13.11.2025 10:00:00&date_end=15.11.2025 11:00:00';

    public function executeComponent()
    {
        try {
            $this->checkModules();
            $this->getUserPosition();
            $this->getAvailableCategories();
            $this->getAvailableCars();
            $this->includeComponentTemplate();
        } catch (Exception $e) {
            ShowError($e->getMessage());
        }
    }

    /**
     * @throws \Bitrix\Main\LoaderException
     */
    private function checkModules(): void
    {
        if (!Loader::includeModule('iblock')) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_IBLOCK_NOT_CONNECTED'));
        }

        if (!Loader::includeModule('highloadblock')) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_HIGHLOADBLOCK_NOT_CONNECTED'));
        }
    }

    /**
     * @throws \Bitrix\Main\ArgumentException
     * @throws \Bitrix\Main\ObjectPropertyException
     * @throws \Bitrix\Main\SystemException
     */
    private function getUserPosition(): void
    {
        global $USER;

        if (!$USER->IsAuthorized()) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_NOT_AUTHORIZED'));
        }

        $user = UserTable::getList([
            'select' => ['ID', 'UF_POSITION'],
            'filter' => ['=ID' => $USER->GetID()]
        ])->fetch();

        if (!$user || !$user['UF_POSITION']) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_NOT_CONFIGURED_FOR_YOUR_POSITION'));
        }

        $this->arResult['USER_POSITION'] = $user['UF_POSITION'];
    }

    /**
     * @throws \Bitrix\Main\ArgumentException
     * @throws \Bitrix\Main\ObjectPropertyException
     * @throws \Bitrix\Main\SystemException
     */
    private function getAvailableCategories(): void
    {
        if (!$this->arResult['USER_POSITION']) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_NOT_CONFIGURED_FOR_YOUR_POSITION'));
        }

        $strEntityDataClass = $this->getEntityDataClass(self::HLBLOCK_POSITION_CATEGORY_ACCESS_ID);

        $result = $strEntityDataClass::getList(array(
            'select' => array('UF_CATEGORY'),
            'filter' => array('=UF_POSITION' => $this->arResult['USER_POSITION'])
        ));

        $categories = [];
        while ($row = $result->fetch()) {
            $categories[] = $row['UF_CATEGORY'];
        }

        if (!$categories) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_NOT_CAR_FOR_POSITION'));
        }

        $this->arResult['AVAILABLE_CATEGORIES'] = $categories;
    }

    /**
     * @throws Exception
     */
    private function getAvailableCars(): void
    {
        $request = Context::getCurrent()->getRequest();
        $dateStart = $request->getQuery("date_start");
        $dateEnd = $request->getQuery("date_end");

        if (!$dateStart || !$dateEnd) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_EMPTY_DATE', [
                '#EXAMPLE#' => $this->dateExampleGetParam
            ]));
        }

        try {
            $dateStart = new DateTime($dateStart);
            $dateEnd = new DateTime($dateEnd);
        } catch (Exception $e) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_INVALID_FORMAT_DATE', [
                '#EXAMPLE#' => $this->dateExampleGetParam
            ]));
        }

        if ($dateStart >= $dateEnd) {
            throw new Exception(GetMessage('CAR_CLASS_EXCEPTION_START_DATE_IS_GREATER'));
        }

        $busyCarsIds = $this->getBusyCars($dateStart, $dateEnd) ?? [];
        $cars = \CIBlockElement::GetList(
            ['NAME' => 'ASC'],
            [
                'IBLOCK_ID' => self::IBLOCK_CARS_ID,
                'ACTIVE' => 'Y',
                'PROPERTY_CATEGORY' => $this->arResult['AVAILABLE_CATEGORIES']
            ],
            false,
            false,
            ['ID', 'NAME']
        );

        $availableCars = [];
        while ($car = $cars->Fetch()) {
            if (in_array($car['ID'], $busyCarsIds)) {
                continue;
            }
            $availableCars[] = [
                'NAME' => $car['NAME'],
            ];
        }

        $this->arResult['CARS'] = $availableCars;
        $this->arResult['DATE_START'] = $dateStart->format($this->dateFormat);
        $this->arResult['DATE_END'] = $dateEnd->format($this->dateFormat);
    }

    /**
     * @param DateTime $dateStart
     * @param DateTime $dateEnd
     * @return array
     */
    private function getBusyCars(DateTime $dateStart, DateTime $dateEnd): array
    {
        $dateStart = $dateStart->format($this->dateFormat);
        $dateEnd = $dateEnd->format($this->dateFormat);

        $bookings = \CIBlockElement::GetList(
            [],
            [
                'IBLOCK_ID' => self::IBLOCK_BOOKINGS_ID,
                'ACTIVE' => 'Y',
                [
                    'LOGIC' => 'OR',
                    [
                        '>=DATE_ACTIVE_FROM' => $dateStart,
                        '<=DATE_ACTIVE_FROM' => $dateEnd,
                    ],
                    [
                        '>=DATE_ACTIVE_TO' => $dateStart,
                        '<=DATE_ACTIVE_TO' => $dateEnd,
                    ],
                    [
                        '<=DATE_ACTIVE_FROM' => $dateStart,
                        '>=DATE_ACTIVE_TO' => $dateEnd,
                    ]
                ]
            ],
            false,
            false,
            ['ID', 'PROPERTY_CAR_REF']
        );

        $busyCarIds = [];
        while ($booking = $bookings->Fetch()) {

            if (!empty($booking['PROPERTY_CAR_REF_VALUE'])) {
                $busyCarIds[] = $booking['PROPERTY_CAR_REF_VALUE'];
            }
        }

        return $busyCarIds;
    }

    /**
     * @param $hlBlockId
     * @return string
     * @throws \Bitrix\Main\ArgumentException
     * @throws \Bitrix\Main\ObjectPropertyException
     * @throws \Bitrix\Main\SystemException
     */
    private function getEntityDataClass($hlBlockId): string
    {
        if (empty($hlBlockId) || $hlBlockId < 1) {
            return false;
        }

        $hlblock = HLBT::getById($hlBlockId)->fetch();
        if (!$hlblock) {
            throw new Exception("CAR_CLASS_EXCEPTION_HIGHLOADBLOCK_NOT_FOUND", [
                '#HLBLOCK_ID#' => $hlBlockId
            ]);
        }
        $entity = HLBT::compileEntity($hlblock);
        $entityDataClass = $entity->getDataClass();
        return $entityDataClass;
    }

}