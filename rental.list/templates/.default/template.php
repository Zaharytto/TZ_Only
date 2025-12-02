<?if(!defined("B_PROLOG_INCLUDED") || B_PROLOG_INCLUDED!==true)die();
/** @var array $arResult */


 if ($arResult) {?>
    <div>
        <?if ($arResult['DATE_START'] && $arResult['DATE_END']) {?>
            <div>
                <p><b><? echo GetMessage('CAR_TEMPLATE_TITLE_TIME') ?></b></p>
                <p>
                    <? echo GetMessage('CAR_TEMPLATE_TIME_START') ?>
                    <? echo $arResult['DATE_START']?></p>
                <p>
                    <? echo GetMessage('CAR_TEMPLATE_TIME_END') ?>
                    <? echo $arResult['DATE_END']?>
                </p>
            </div>
        <?}?>
        <?if ($arResult['CARS']) {?>
            <div>
                <p><b><? echo GetMessage('CAR_TEMPLATE_LIST_CARS') ?></b></p>
                <?foreach($arResult['CARS'] as $car) {?>
                    <ul>
                        <? echo '<li>' . $car['NAME'] . '</li>' ?>
                    </ul>
                <?}?>
            </div>
        <?}?>
    </div>
<?}?>
